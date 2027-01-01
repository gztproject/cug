<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\SiteTime;
use App\Entity\Attachment;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\Venue;
use App\Form\LetterType;
use App\Repository\AttachmentRepository;
use App\Repository\ContactRepository;
use App\Repository\EquipmentItemRepository;
use App\Repository\PerformanceRepository;
use App\Security\Permission;
use App\Service\MailSender;
use App\Service\RecordPresenter;
use App\Sharing\Letter;
use App\Sharing\LetterSender;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sending a show or venue to somebody without an account. Whoever sees a record can send it, since they could copy it
 * into a letter of their own too, but only what they see. Notes about contacts, who works, and what went
 * wrong at a performance can't be sent at all.
 */
final class LetterController extends AppController
{
    public function __construct(
        private readonly LetterSender $letters,
        private readonly MailSender $mail,
        private readonly ContactRepository $contacts,
        private readonly AttachmentRepository $attachments,
        private readonly RecordPresenter $presenter,
        private readonly TranslatorInterface $translator,
        #[Target('letter.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    /** With a venue in the address, it starts with that venue's own email address. */
    #[Route('/shows/{id:show}/send', name: 'app_show_letter', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'show', statusCode: 404)]
    public function show(Request $request, Show $show, PerformanceRepository $performances, SiteTime $time, #[MapQueryParameter] ?string $venue = null): Response
    {
        $visible = $performances->findOfShow($show, $this->currentUser());
        $coming = $time->split($visible)['coming'];
        $addresses = [];
        $to = null;
        foreach ($visible as $performance) {
            $place = $performance->getVenue();
            if (null !== $place?->getEmail()) {
                $addresses[$place->getEmail()] = $place->getName();
                $to = $place->getId()->toRfc4122() === $venue ? $place->getEmail() : $to;
            }
        }

        return $this->letter(
            $request,
            $show,
            array_filter(['description' => null !== $show->getDescription(), 'performances' => [] !== $coming, 'remarks' => null !== $show->getRemarks()]),
            ['description'],
            $this->attachments->findOfShow($show, $visible, $this->currentUser()),
            $addresses,
            $to,
            $coming,
        );
    }

    #[Route('/venues/{id:venue}/send', name: 'app_venue_letter', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    public function venue(Request $request, Venue $venue, EquipmentItemRepository $equipment): Response
    {
        return $this->letter(
            $request,
            $venue,
            array_filter([
                'access' => null !== $venue->getAccess(),
                'stage' => array_any($venue->getActiveSpaces(), static fn (Space $space): bool => $space->isDescribed()),
                'equipment' => [] !== $equipment->findAtVenue($venue),
                'remarks' => null !== $venue->getRemarks(),
            ]),
            ['access', 'stage', 'equipment'],
            $this->attachments->findAtVenue($venue, $this->currentUser()),
        );
    }

    /**
     * @param array<string, true>   $parts     the ones that there is something in
     * @param list<string>          $usual     the parts that are ticked from the start
     * @param list<Attachment>      $files
     * @param array<string, string> $addresses names of venues by their address
     * @param list<Performance>     $coming
     */
    private function letter(Request $request, Show|Venue $about, array $parts, array $usual, array $files, array $addresses = [], ?string $to = null, array $coming = []): Response
    {
        $user = $this->currentUser();
        $letter = new Letter($about, $request->getLocale());
        $letter->parts = array_values(array_intersect($usual, array_keys($parts)));
        $letter->to = $to;
        $form = $this->createForm(LetterType::class, $letter, [
            'parts' => array_keys($parts),
            'files' => $files,
            'contacts' => $this->contacts->findAt($about, $user),
        ])->handleRequest($request);
        $isReady = $this->mail->isConfigured();

        if ($isReady && $form->isSubmitted() && $form->isValid()) {
            if (!$this->limiter->create($user->getUserIdentifier())->consume()->isAccepted()) {
                throw new TooManyRequestsHttpException();
            }
            if ($this->letters->send($letter, $user, $coming)) {
                $this->addFlash('success', $this->translator->trans('letter.sent', ['email' => $letter->to]));

                return $this->redirect($this->presenter->url($about), Response::HTTP_SEE_OTHER);
            }
            // What they wrote and chose stays in the form.
            $this->addFlash('error', 'letter.not_sent');

            return $this->render('letter/new.html.twig', ['form' => $form, 'about' => $about, 'addresses' => $addresses, 'is_ready' => true], new Response(status: Response::HTTP_SERVICE_UNAVAILABLE));
        }

        return $this->render('letter/new.html.twig', ['form' => $form, 'about' => $about, 'addresses' => $addresses, 'is_ready' => $isReady]);
    }
}
