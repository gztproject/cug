<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Contact;
use App\Entity\ContactLink;
use App\Entity\Show;
use App\Entity\ShowContact;
use App\Entity\Venue;
use App\Entity\VenueContact;
use App\Form\ContactLinkType;
use App\Form\ContactType;
use App\Repository\ContactRepository;
use App\Security\Permission;
use App\Service\RecordPresenter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ContactController extends AppController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ContactRepository $contacts,
        private readonly RecordPresenter $presenter,
    ) {
    }

    #[Route('/contacts', name: 'app_contact_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('contact/index.html.twig', ['contacts' => $this->contacts->findAllVisibleTo($this->currentUser())]);
    }

    #[Route('/contacts/new', name: 'app_contact_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[MapQueryParameter] bool $self = false): Response
    {
        $contact = new Contact($this->currentUser(), $this->defaultScope(everyone: false));
        if ($self) {
            $contact->setName($this->currentUser()->getName())->setEmail($this->currentUser()->getEmail())->setAccount($this->currentUser());
        }
        $form = $this->createForm(ContactType::class, $contact)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($contact);
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_contact_show', ['id' => $contact->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('contact/form.html.twig', ['form' => $form, 'contact' => null, 'place' => null]);
    }

    #[Route('/contacts/{id:contact}', name: 'app_contact_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'contact', statusCode: 404)]
    public function show(Contact $contact): Response
    {
        return $this->render('contact/show.html.twig', [
            'contact' => $contact,
            'venues' => $this->contacts->findVenuesOf($contact, $this->currentUser()),
            'shows' => $this->contacts->findShowsOf($contact, $this->currentUser()),
        ]);
    }

    #[Route('/contacts/{id:contact}/edit', name: 'app_contact_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'contact')]
    public function edit(Request $request, Contact $contact): Response
    {
        $form = $this->createForm(ContactType::class, $contact)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_contact_show', ['id' => $contact->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('contact/form.html.twig', ['form' => $form, 'contact' => $contact, 'place' => null]);
    }

    /** Everything held about a person that the user can see, to hand over on request. */
    #[Route('/contacts/{id:contact}/export', name: 'app_contact_export', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'contact', statusCode: 404)]
    public function export(Contact $contact): JsonResponse
    {
        $response = new JsonResponse([
            'name' => $contact->getName(),
            'organisation' => $contact->getOrganisation(),
            'phone' => $contact->getPhone(),
            'email' => $contact->getEmail(),
            'account' => $contact->getAccount()?->getName(),
            'remarks' => $contact->getRemarks(),
            'venues' => array_map(static fn (VenueContact $link): array => [
                'venue' => $link->getVenue()->getName(),
                'role' => $link->getRole(),
            ], $this->contacts->findVenuesOf($contact, $this->currentUser())),
            'shows' => array_map(static fn (ShowContact $link): array => [
                'show' => $link->getShow()->getTitle(),
                'role' => $link->getRole(),
            ], $this->contacts->findShowsOf($contact, $this->currentUser())),
            'kept_by' => $contact->getCrew()?->getName() ?? $contact->getOwner()->getName(),
            'visibility' => $contact->getVisibility()->value,
            'created' => $contact->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated' => $contact->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ]);
        $response->setEncodingOptions(\JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        $response->headers->set('Content-Disposition', 'attachment; filename="contact.json"');

        return $response;
    }

    #[Route('/venues/{id:venue}/contacts/new', name: 'app_venue_contact_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'venue')]
    public function newAtVenue(Request $request, Venue $venue): Response
    {
        return $this->newAt($request, $venue);
    }

    #[Route('/venues/{id:venue}/contacts/add', name: 'app_venue_contact_add', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'venue')]
    public function addToVenue(Request $request, Venue $venue): Response
    {
        return $this->handleLink($request, new VenueContact($venue), true);
    }

    #[Route('/venue-contacts/{id:link}/edit', name: 'app_venue_contact_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'link')]
    public function editVenueLink(Request $request, VenueContact $link): Response
    {
        return $this->handleLink($request, $link, false);
    }

    #[Route('/venue-contacts/{id:link}/remove', name: 'app_venue_contact_remove', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::EDIT, subject: 'link')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function removeVenueLink(VenueContact $link): Response
    {
        return $this->removeLink($link);
    }

    #[Route('/shows/{id:show}/contacts/new', name: 'app_show_contact_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'show', statusCode: 404)]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'show')]
    public function newAtShow(Request $request, Show $show): Response
    {
        return $this->newAt($request, $show);
    }

    #[Route('/shows/{id:show}/contacts/add', name: 'app_show_contact_add', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'show', statusCode: 404)]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'show')]
    public function addToShow(Request $request, Show $show): Response
    {
        return $this->handleLink($request, new ShowContact($show), true);
    }

    #[Route('/show-contacts/{id:link}/edit', name: 'app_show_contact_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'link')]
    public function editShowLink(Request $request, ShowContact $link): Response
    {
        return $this->handleLink($request, $link, false);
    }

    #[Route('/show-contacts/{id:link}/remove', name: 'app_show_contact_remove', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::EDIT, subject: 'link')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function removeShowLink(ShowContact $link): Response
    {
        return $this->removeLink($link);
    }

    private function newAt(Request $request, Venue|Show $place): Response
    {
        $contact = new Contact($this->currentUser(), $this->defaultScope(everyone: false));
        $form = $this->createForm(ContactType::class, $contact, ['role_at' => $place])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $role = $form->get('role')->getData();
            $this->entityManager->persist($contact);
            $this->entityManager->persist(ContactLink::between($place, $contact)->setRole(\is_string($role) ? $role : null));
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToContactsOf($place);
        }

        return $this->render('contact/form.html.twig', ['form' => $form, 'contact' => null, 'place' => $place, 'type' => self::typeOf($place)]);
    }

    private function handleLink(Request $request, ContactLink $link, bool $new): Response
    {
        $form = $this->createForm(ContactLinkType::class, $link, ['with_contact' => $new])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($link);
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToContactsOf($link->getPlace());
        }

        return $this->render('contact/link_form.html.twig', ['form' => $form, 'link' => $link, 'is_new' => $new, 'type' => self::typeOf($link->getPlace())]);
    }

    private function removeLink(ContactLink $link): Response
    {
        $this->entityManager->remove($link);
        $this->entityManager->flush();
        $this->addFlash('success', 'contact.unlinked_from_'.self::typeOf($link->getPlace()));

        return $this->redirectToContactsOf($link->getPlace());
    }

    private function redirectToContactsOf(Venue|Show $place): Response
    {
        return $this->redirect($this->presenter->url($place, 'contacts'), Response::HTTP_SEE_OTHER);
    }

    /** As in the names of routes and texts. */
    private static function typeOf(Venue|Show $place): string
    {
        return $place instanceof Venue ? 'venue' : 'show';
    }
}
