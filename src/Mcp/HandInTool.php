<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Mcp;

use App\Entity\Scope;
use App\Entity\Venue;
use App\Entity\VenueImport;
use App\Enum\CrewRole;
use App\Exchange\Candidate;
use App\Exchange\Change;
use App\Exchange\ExchangeReader;
use App\Exchange\ImportPlanner;
use App\Exchange\InvalidExchangeFile;
use App\Exchange\PlannedVenue;
use App\Exchange\Problem;
use App\Repository\VenueImportRepository;
use App\Security\Permission;
use League\Bundle\OAuth2ServerBundle\Manager\ClientManagerInterface;
use League\Bundle\OAuth2ServerBundle\Security\Authentication\Token\OAuth2Token;
use Mcp\Capability\Registry\Loader\LoaderInterface;
use Mcp\Capability\RegistryInterface;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The one tool that leaves something behind: a venue that waits until the person has looked at it on the site.
 *
 * What Claude read on the web may be wrong, and may even have been written to mislead it. So nothing here creates or
 * changes a venue, and no answer to Claude can: that takes somebody who is signed in to the site itself.
 */
final readonly class HandInTool implements LoaderInterface
{
    private const string NAME = 'hand_in_venue';

    public function __construct(
        private Records $records,
        private VenueSchema $schema,
        private HandInFile $file,
        private ExchangeReader $reader,
        private ImportPlanner $planner,
        private VenueImportRepository $waiting,
        private Security $security,
        private ClientManagerInterface $clients,
        private TranslatorInterface $translator,
        #[Target('hand_in.limiter')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    /** By hand and not with an attribute, because the form comes from a file. */
    public function load(RegistryInterface $registry): void
    {
        $registry->registerTool(new Tool(
            self::NAME,
            'Hand in a venue',
            $this->schema->build(),
            'Hands in one venue, new or with improvements to one that CUG already has, for the person to look at. Nothing is added or changed until they have decided on the website, item by item. To improve one, read it with get_venue first, give its id as venue_id, and hand in only what is new or different, with the ids of the spaces and the equipment that it is about; nothing is ever removed, so say in your answer to the person what should go. Only what a source says, no guesses and no persons. Bars and the sections of a seating plan are taken as a whole, so hand in all of them or none. The answer has the address where the person looks at it, which you must give them, and what CUG noticed. If something isn\'t right, nothing is kept and the answer says what to correct.',
            new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
        ), [$this, 'handIn']);
    }

    /** @param array<mixed> $venue */
    public function handIn(array $venue, ?string $venue_id = null): CallToolResult
    {
        $user = $this->records->user();
        if (!$this->limiter->create($user->getUserIdentifier())->consume()->isAccepted()) {
            throw $this->records->refusal('mcp.too_often');
        }
        $target = null === $venue_id ? null : $this->records->get(Venue::class, $venue_id);
        if (null !== $target && ($target->isArchived() || !$this->security->isGranted(Permission::EDIT, $target))) {
            throw $this->records->refusal($target->isArchived() ? 'mcp.venue_archived' : 'mcp.venue_not_yours', ['name' => $target->getName()]);
        }
        if ($this->waiting->countHandedIn($user) >= VenueImportRepository::MOST_HANDED_IN) {
            throw $this->records->refusal('mcp.too_many_waiting', ['count' => VenueImportRepository::MOST_HANDED_IN]);
        }

        $content = $this->file->make($venue, $target);
        try {
            $file = $this->reader->read($content);
        } catch (InvalidExchangeFile $problem) {
            throw $this->records->refusal($problem->reason, $problem->parameters);
        }
        // Who would keep it, the person chooses later. This is what the page begins with.
        $planned = $this->planner->plan($file, $user, new Scope($user->getCrews(CrewRole::Editor)[0] ?? null, $user->mayShareWithEveryone()))->venues[0];
        if ([] !== $planned->problems) {
            throw $this->explain($planned);
        }
        $improved = null === $target ? null : $planned->candidate($target->getId()->toRfc4122());
        if (null !== $improved && [] === $improved->changes()) {
            return Records::answer(['kept' => false, 'message' => $this->translator->trans('mcp.nothing_new', ['name' => $improved->venue->getName()])]);
        }

        return $this->answer($this->waiting->keepHandedIn($user, $content, $this->client(), $planned->record->name), $planned, $improved);
    }

    private function answer(VenueImport $import, PlannedVenue $planned, ?Candidate $improved): CallToolResult
    {
        $others = array_values(array_filter($planned->candidates, static fn (Candidate $candidate): bool => $candidate !== $improved));

        return Records::answer(Records::known([
            'kept' => true,
            'look_at_it_here' => $this->records->address('app_venue_import_preview', $import->getId()),
            'waits_until' => $import->waitsUntil()->format('Y-m-d'),
            'message' => $this->translator->trans(null === $improved ? 'mcp.waiting_new' : 'mcp.waiting_improved', ['name' => $improved?->venue->getName() ?? $planned->record->name]),
            'differences' => null === $improved ? null : array_map($this->change(...), array_values($improved->changes())),
            // The page offers each of them, so there is no need to hand it in again.
            'may_be_the_same_as' => [] === $others ? null : array_map(fn (Candidate $candidate): array => Records::known([
                'id' => $candidate->id(),
                'name' => $candidate->venue->getName(),
                'city' => $candidate->venue->getCity(),
                'page' => $this->records->address('app_venue_show', $candidate->venue->getId()),
            ]), $others),
        ]));
    }

    /** @return array<string, mixed> */
    private function change(Change $change): array
    {
        return Records::known([
            'what' => $this->translator->trans($change->label).(null === $change->context ? '' : ' ('.$change->context.')'),
            'now' => $change->before,
            'then' => $change->after,
        ]);
    }

    private function explain(PlannedVenue $planned): ToolCallException
    {
        $lines = array_map(fn (Problem $problem): string => \sprintf(
            '- %s%s: %s',
            $this->translator->trans($problem->field),
            null === $problem->position ? '' : ' ('.$this->translator->trans('import.position', ['number' => $problem->position]).')',
            $this->translator->trans($problem->message, $problem->parameters),
        ), $planned->problems);

        return new ToolCallException($this->translator->trans('mcp.not_right')."\n".implode("\n", $lines));
    }

    /** As the person sees it among their connected devices: "Claude" or "Claude Code". */
    private function client(): string
    {
        $token = $this->security->getToken();

        return ($token instanceof OAuth2Token ? $this->clients->find($token->getOAuthClientId())?->getName() : null) ?? HandInFile::SOURCE_NAME;
    }
}
