<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Command;

use App\Entity\Crew;
use App\Entity\Scope;
use App\Enum\CrewRole;
use App\Exchange\Action;
use App\Exchange\Candidate;
use App\Exchange\Change;
use App\Exchange\Decision;
use App\Exchange\ExchangeFormat;
use App\Exchange\ExchangeReader;
use App\Exchange\ImportPlan;
use App\Exchange\ImportPlanner;
use App\Exchange\ImportResult;
use App\Exchange\InvalidExchangeFile;
use App\Exchange\PlannedVenue;
use App\Exchange\VenueImporter;
use App\Repository\UserRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand('app:venues:import', 'Adds venues from an exchange file, with the rights of one user')]
final readonly class ImportVenuesCommand
{
    public function __construct(
        private UserRepository $users,
        private ExchangeReader $reader,
        private ImportPlanner $planner,
        private VenueImporter $importer,
        private TokenStorageInterface $tokens,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The file, or - to read it from standard input')] string $file,
        #[Option('Email address of the user who imports')] string $user = '',
        #[Option('Short name of the crew that keeps the new venues. Without it, the user does')] string $crew = '',
        #[Option('Everybody who is signed in sees the new venues')] bool $everyone = false,
        #[Option('Fill in what is missing at venues that were imported before')] bool $fill = false,
        #[Option('Also replace what is different there')] bool $replace = false,
        #[Option('Also add venues that look like one that is already here')] bool $addSimilar = false,
        #[Option('Import the rest when something is wrong with some of the venues')] bool $skipInvalid = false,
        #[Option('Only show what would happen')] bool $dryRun = false,
    ): int {
        $found = $this->users->findBy(['email' => mb_strtolower(trim($user)), 'active' => true], ['createdAt' => 'ASC']);
        if (1 !== \count($found)) {
            $io->error([] === $found ? 'No active user has this address. Give it with --user.' : 'Several users have this address, so it is not clear who imports.');

            return Command::INVALID;
        }
        $importing = $found[0];
        $keeper = '' === $crew ? null : array_find($importing->getCrews(CrewRole::Editor), static fn (Crew $one): bool => $one->getSlug() === $crew);
        if (('' !== $crew && null === $keeper) || ($everyone && !$importing->mayShareWithEveryone()) || !$importing->hasCrew()) {
            $io->error('This user may not add venues like that. It takes the right to edit in the crew, or in some crew to share with everyone.');

            return Command::INVALID;
        }
        $scope = new Scope($keeper, $everyone);

        // One byte more than allowed is enough to be refused.
        $content = '-' === $file || is_file($file) ? file_get_contents('-' === $file ? 'php://stdin' : $file, length: ExchangeFormat::MAX_BYTES + 1) : false;
        if (false === $content) {
            $io->error('This file cannot be read.');

            return Command::INVALID;
        }
        try {
            $exchange = $this->reader->read($content);
        } catch (InvalidExchangeFile $problem) {
            $io->error($this->translator->trans($problem->reason, $problem->parameters, locale: 'en'));

            return Command::FAILURE;
        }

        $decide = static fn (ImportPlan $plan): array => self::decide($plan, $fill || $replace, $replace, $addSimilar);
        $before = $this->tokens->getToken();
        // For the rights on existing venues, and for the activity log.
        $this->tokens->setToken(new UsernamePasswordToken($importing, 'main', $importing->getRoles()));
        try {
            $plan = $this->planner->plan($exchange, $importing, $scope);
            $this->show($io, $plan, $decide($plan));
            if ($plan->count('invalid') > 0 && !$skipInvalid) {
                $io->error('Nothing was imported. Correct the file, or leave these out with --skip-invalid.');

                return Command::FAILURE;
            }
            if ($dryRun) {
                $io->note('Dry run: nothing was saved.');

                return Command::SUCCESS;
            }
            $result = $this->importer->import($exchange, $importing, $scope, $decide);
        } finally {
            $this->tokens->setToken($before);
        }
        \assert($result instanceof ImportResult);
        if ([] !== $result->rejected) {
            $io->error(\sprintf('Nothing was imported. Two venues in the file are the same one here: %s.', implode(', ', $result->rejected)));

            return Command::FAILURE;
        }
        $io->success(\sprintf('%d added, %d updated, %d left as they were.', $result->count(Action::Create), $result->count(Action::Update), \count($plan->venues) - $result->count(Action::Create) - $result->count(Action::Update)));

        return Command::SUCCESS;
    }

    /** @return array<int, Decision> */
    private static function decide(ImportPlan $plan, bool $fill, bool $replace, bool $addSimilar): array
    {
        $decisions = [];
        foreach ($plan->venues as $planned) {
            $decision = null;
            $status = $planned->status();
            if ('new' === $status || ('similar' === $status && $addSimilar)) {
                $decision = new Decision(Action::Create);
            } elseif ('imported' === $status && $fill) {
                // The first is the most likely one, and one that this user may change if there is any.
                $keys = array_keys(array_filter($planned->candidates[0]->changes(), static fn (Change $change): bool => $replace || $change->fills()));
                $decision = [] === $keys ? null : new Decision(Action::Update, $planned->candidates[0]->id(), $keys);
            }
            $decisions[$planned->record->number] = $decision ?? new Decision(Action::Skip);
        }

        return $decisions;
    }

    /** @param array<int, Decision> $decisions */
    private function show(SymfonyStyle $io, ImportPlan $plan, array $decisions): void
    {
        $rows = [];
        foreach ($plan->venues as $planned) {
            $record = $planned->record;
            $rows[] = array_map(OutputFormatter::escape(...), [
                (string) $record->number,
                $record->name,
                $record->city ?? '',
                [] === $planned->problems ? $decisions[$record->number]->action->value : 'invalid',
                $this->remark($planned),
                $record->isUncertain() ? 'low confidence' : '',
            ]);
        }
        $io->writeln(OutputFormatter::escape(\sprintf('From: %s', $plan->file->sourceName)));
        $io->table(['', 'Venue', 'Town', 'Action', 'Why', ''], $rows);
    }

    private function remark(PlannedVenue $planned): string
    {
        return match ($planned->status()) {
            'invalid' => implode("\n", array_map(fn ($problem): string => \sprintf(
                '%s%s: %s',
                $this->translator->trans($problem->field, locale: 'en'),
                null === $problem->position ? '' : ' ('.$problem->position.')',
                $this->translator->trans($problem->message, $problem->parameters, locale: 'en'),
            ), $planned->problems)),
            'similar' => 'looks like '.implode(' and ', array_map(static fn (Candidate $candidate): string => $candidate->venue->getName(), $planned->candidates)),
            'imported' => \sprintf('imported before, %d differences', \count($planned->candidates[0]->changes())),
            default => 'new',
        };
    }
}
