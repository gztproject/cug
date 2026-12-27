<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Contact;
use App\Entity\Crew;
use App\Entity\CrewMembership;
use App\Entity\Invitation;
use App\Entity\User;
use App\Form\InvitationType;
use App\Form\RegistrationType;
use App\Repository\ContactRepository;
use App\Repository\CrewMembershipRepository;
use App\Repository\CrewRepository;
use App\Repository\UserRepository;
use App\Security\AdminView;
use App\Security\LocalLoginGuard;
use App\Security\Oidc\OidcSettings;
use App\Security\Permission;
use App\Service\InvitationManager;
use App\Service\MailSender;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

final class InvitationController extends AppController
{
    use TargetPathTrait;

    /** In the session: what was just sent. */
    public const string NEW_LINK = 'invitation_link';
    private const string TOKEN = '[A-Za-z0-9_-]{43}';

    public function __construct(
        private readonly InvitationManager $invitations,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly CrewMembershipRepository $memberships,
        private readonly MailSender $mail,
        #[Target('invitation.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('/crews/{id:crew}/invite', name: 'app_invitation_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::MANAGE, subject: 'crew')]
    public function new(Request $request, Crew $crew, ContactRepository $contacts, #[MapQueryParameter] ?string $contact = null): Response
    {
        $invitation = new Invitation($crew);
        $person = null !== $contact && Uuid::isValid($contact) ? $contacts->find($contact) : null;
        if (null !== $person && $this->mayInvite($person, $crew)) {
            $invitation->setContact($person)->setName($person->getName())->setEmail($person->getEmail() ?? '');
        }

        $form = $this->createForm(InvitationType::class, $invitation)->handleRequest($request);

        return $this->sendWhenValid($form, $invitation, $request) ?? $this->render('crew/form.html.twig', [
            'form' => $form,
            'crew' => $crew,
            'heading' => $this->translator->trans('invitation.new'),
            'submit' => 'invitation.send',
            'intro' => null === $invitation->getContact() ? null : $this->translator->trans('invitation.for_contact', ['name' => $invitation->getContact()->getName()]),
            'without_mail' => !$this->mail->isConfigured(),
        ]);
    }

    /** How administrators of the site add somebody, to any crew. */
    #[Route('/admin/invite', name: 'app_admin_invite', methods: ['GET', 'POST'])]
    #[IsGranted(AdminView::ATTRIBUTE)]
    public function newInAnyCrew(Request $request, CrewRepository $crews): Response
    {
        $all = $crews->findBy([], ['name' => 'ASC']);
        if ([] === $all) {
            $this->addFlash('error', 'invitation.no_crew_yet');

            return $this->redirectToRoute('app_crew_index');
        }

        $invitation = new Invitation($all[0]);
        $form = $this->createForm(InvitationType::class, $invitation, ['crews' => $all])->handleRequest($request);
        $crew = $form->get('crew')->getData();
        if ($crew instanceof Crew) {
            $invitation->setCrew($crew);
        }

        return $this->sendWhenValid($form, $invitation, $request) ?? $this->render('crew/form.html.twig', [
            'form' => $form,
            'heading' => $this->translator->trans('admin.invite_user'),
            'submit' => 'invitation.send',
            'without_mail' => !$this->mail->isConfigured(),
        ]);
    }

    #[Route('/invitations/{id:invitation}/renew', name: 'app_invitation_renew', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::MANAGE, subject: 'invitation')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function renew(Request $request, Invitation $invitation): Response
    {
        return $this->send($invitation, $request->getSession());
    }

    #[Route('/invitations/{id:invitation}/withdraw', name: 'app_invitation_withdraw', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::MANAGE, subject: 'invitation')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function withdraw(Invitation $invitation): Response
    {
        $crew = $invitation->getCrew();
        $this->entityManager->remove($invitation);
        $this->entityManager->flush();
        $this->addFlash('success', 'invitation.withdrawn');

        return $this->redirectToRoute('app_crew_show', ['id' => $crew->getId()], Response::HTTP_SEE_OTHER);
    }

    /** What the link opens: a new account for somebody who isn't signed in, or a button for somebody who is. */
    #[Route('/invitation/{token}', name: 'app_invitation_accept', requirements: ['token' => self::TOKEN], methods: ['GET', 'POST'])]
    public function accept(Request $request, string $token, UserPasswordHasherInterface $hasher, UserRepository $users, LocalLoginGuard $localLogin, OidcSettings $oidc, Security $security): Response
    {
        $invitation = $this->invitations->find($token);
        if (null === $invitation) {
            return $this->render('crew/invitation_gone.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
        }

        $form = null;
        if (null === $this->getUser()) {
            // Whoever signs in from here comes back.
            $this->saveTargetPath($request->getSession(), 'main', $request->getPathInfo());
            if ($localLogin->isEnabled()) {
                $user = new User()->setName($invitation->getName())->setEmail($invitation->getEmail());
                $form = $this->createForm(RegistrationType::class, $user)->handleRequest($request);
                if ($form->isSubmitted() && null !== $users->findLocalByEmail($user->getEmail())) {
                    $form->get('email')->addError(new FormError($this->translator->trans('invitation.has_account', domain: 'validators')));
                }
                if ($form->isSubmitted() && $form->isValid()) {
                    $password = $form->get('password')->getData();
                    \assert(\is_string($password));
                    $user->setPasswordHash($hasher->hashPassword($user, $password));
                    $crew = $invitation->getCrew();
                    $this->invitations->accept($invitation, $user);
                    $this->removeTargetPath($request->getSession(), 'main');
                    $security->login($user, 'form_login', 'main');

                    return $this->welcome($crew);
                }
            }
        }

        return $this->render('crew/invitation.html.twig', ['invitation' => $invitation, 'token' => $token, 'form' => $form, 'local_login' => $localLogin->isEnabled(), 'oidc' => $oidc]);
    }

    #[Route('/invitation/{token}/join', name: 'app_invitation_join', requirements: ['token' => self::TOKEN], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function join(string $token): Response
    {
        $invitation = $this->invitations->find($token);
        if (null === $invitation) {
            return $this->redirectToRoute('app_invitation_accept', ['token' => $token], Response::HTTP_SEE_OTHER);
        }
        $crew = $invitation->getCrew();
        $this->invitations->accept($invitation, $this->currentUser());

        return $this->welcome($crew);
    }

    /**
     * @param FormInterface<Invitation> $form
     *
     * @return ?Response null when the form has to be shown
     */
    private function sendWhenValid(FormInterface $form, Invitation $invitation, Request $request): ?Response
    {
        if (!$form->isSubmitted()) {
            return null;
        }
        if (array_any($this->memberships->findIn($invitation->getCrew()), static fn (CrewMembership $membership): bool => $membership->getUser()->getEmail() === $invitation->getEmail())) {
            $form->get('email')->addError(new FormError($this->translator->trans('invitation.already_member', domain: 'validators')));
        }
        if (!$form->isValid()) {
            return null;
        }

        // Asking the same person again replaces what they were sent before.
        $earlier = $this->entityManager->getRepository(Invitation::class)->findOneBy(['crew' => $invitation->getCrew(), 'email' => $invitation->getEmail()]);
        if (null !== $earlier) {
            $invitation = $earlier->setName($invitation->getName())->setRole($invitation->getRole())->setContact($invitation->getContact() ?? $earlier->getContact());
        }
        $note = $form->get('note')->getData();

        return $this->send($invitation, $request->getSession(), \is_string($note) ? $note : '');
    }

    private function send(Invitation $invitation, SessionInterface $session, string $note = ''): Response
    {
        if (!$this->limiter->create($this->currentUser()->getUserIdentifier())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException();
        }
        // The crew's page shows the link once. After that nobody can look it up again.
        $session->set(self::NEW_LINK, ['email' => $invitation->getEmail(), ...$this->invitations->send($invitation, $this->currentUser(), $note)]);

        return $this->redirectToRoute('app_crew_show', ['id' => $invitation->getCrew()->getId(), '_fragment' => 'invitations'], Response::HTTP_SEE_OTHER);
    }

    private function mayInvite(Contact $contact, Crew $crew): bool
    {
        return null === $contact->getAccount()
            && true === $contact->getCrew()?->getId()->equals($crew->getId())
            && $this->isGranted(Permission::EDIT, $contact);
    }

    private function welcome(Crew $crew): Response
    {
        $this->addFlash('success', 'invitation.accepted');

        return $this->redirectToRoute('app_crew_show', ['id' => $crew->getId()], Response::HTTP_SEE_OTHER);
    }
}
