<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Crew;
use App\Entity\CrewMembership;
use App\Entity\Invitation;
use App\Enum\MembershipSource;
use App\Form\CrewType;
use App\Form\MembershipType;
use App\Repository\ContactRepository;
use App\Repository\CrewMembershipRepository;
use App\Repository\CrewRepository;
use App\Repository\VenueRepository;
use App\Security\AdminView;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CrewController extends AppController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CrewMembershipRepository $memberships,
        private readonly AdminView $adminView,
    ) {
    }

    /** The user's own crews. All of them only in the administrator view. */
    #[Route('/crews', name: 'app_crew_index', methods: ['GET'])]
    public function index(CrewRepository $crews): Response
    {
        return $this->render('crew/index.html.twig', [
            'crews' => $this->adminView->isOn() ? $crews->findBy([], ['name' => 'ASC']) : $this->currentUser()->getCrews(),
        ]);
    }

    #[Route('/crews/{id:crew}', name: 'app_crew_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'crew', statusCode: 404)]
    public function show(Request $request, Crew $crew, ContactRepository $contacts, VenueRepository $venues): Response
    {
        $contactOf = [];
        foreach ($contacts->findOfMembers($crew, $this->currentUser()) as $contact) {
            $contactOf[$contact->getAccount()?->getUserIdentifier()] ??= $contact;
        }

        return $this->render('crew/show.html.twig', [
            'crew' => $crew,
            'memberships' => $this->memberships->findIn($crew),
            'contact_of' => $contactOf,
            // Whoever leads the crew puts them on performances and answers for them.
            'outside' => $crew->isCalendarEnabled() && $this->currentUser()->isMemberOf($crew) ? array_values($contacts->findWorkingWith($crew)) : [],
            'venues' => $venues->findOwnedBy($crew),
            'new_link' => $request->getSession()->remove(InvitationController::NEW_LINK),
            'invitations' => $this->isGranted(Permission::MANAGE, $crew)
                ? $this->entityManager->getRepository(Invitation::class)->findBy(['crew' => $crew], ['createdAt' => 'ASC'])
                : [],
        ]);
    }

    #[Route('/crews/{id:crew}/edit', name: 'app_crew_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::MANAGE, subject: 'crew')]
    public function edit(Request $request, Crew $crew): Response
    {
        $name = $crew->getName();
        $form = $this->createForm(CrewType::class, $crew)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToCrew($crew);
        }

        return $this->render('crew/form.html.twig', ['form' => $form, 'crew' => $crew, 'heading' => $name, 'submit' => 'form.save']);
    }

    #[Route('/memberships/{id:membership}/edit', name: 'app_membership_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::MANAGE, subject: 'membership')]
    public function editMembership(Request $request, CrewMembership $membership, TranslatorInterface $translator): Response
    {
        $this->refuseIfFromProvider($membership);
        // Asked before the form changes the role.
        $isLast = $this->isLastAdministrator($membership);
        $role = $membership->getRole();
        $form = $this->createForm(MembershipType::class, $membership)->handleRequest($request);
        if ($form->isSubmitted() && $isLast && $role !== $membership->getRole()) {
            $form->get('role')->addError(new FormError($translator->trans('membership.last_administrator', domain: 'validators')));
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToCrew($membership->getCrew());
        }

        return $this->render('crew/member.html.twig', ['form' => $form, 'membership' => $membership, 'is_last' => $isLast]);
    }

    #[Route('/memberships/{id:membership}/remove', name: 'app_membership_remove', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::MANAGE, subject: 'membership')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function removeMembership(CrewMembership $membership): Response
    {
        $this->refuseIfFromProvider($membership);
        $crew = $membership->getCrew();
        if ($this->isLastAdministrator($membership)) {
            $this->addFlash('error', 'crew.last_administrator');
        } else {
            $membership->getUser()->getMemberships()->removeElement($membership);
            $this->entityManager->flush();
            $this->addFlash('success', 'crew.member_removed');
        }

        return $this->isGranted(Permission::VIEW, $crew) ? $this->redirectToCrew($crew) : $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
    }

    /** Administrators of the site can always appoint somebody else, so they may leave a crew without one. */
    private function isLastAdministrator(CrewMembership $membership): bool
    {
        return !$this->adminView->isOn() && $this->memberships->isLastAdministrator($membership);
    }

    /** The groups at the identity provider would set it again at the next sign-in. */
    private function refuseIfFromProvider(CrewMembership $membership): void
    {
        if (MembershipSource::Oidc === $membership->getSource()) {
            throw $this->createAccessDeniedException();
        }
    }

    private function redirectToCrew(Crew $crew): Response
    {
        return $this->redirectToRoute('app_crew_show', ['id' => $crew->getId()], Response::HTTP_SEE_OTHER);
    }
}
