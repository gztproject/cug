<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Entity\CrewMembership;
use App\Entity\Invitation;
use App\Entity\User;
use App\Enum\MembershipSource;
use App\Repository\AssignmentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class InvitationManager
{
    private const string FORGET_AFTER = '-30 days';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private MailSender $mail,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private AssignmentRepository $assignments,
    ) {
    }

    /**
     * Saves the invitation with a new link and mails that link. An earlier link stops working.
     *
     * @param string $note a few words of the person who invites. They go into the letter and are not kept.
     *
     * @return array{link: string, sent: bool} the link can't be shown again later
     */
    public function send(Invitation $invitation, User $by, string $note = ''): array
    {
        $this->forgetOldOnes();
        $token = $invitation->renew($this->clock->now());
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();
        $link = $this->urls->generate('app_invitation_accept', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);

        $message = new TemplatedEmail()
            ->to(new Address($invitation->getEmail(), $invitation->getName()))
            // A question about it goes to the person who invites, not to a mailbox that nobody reads.
            ->replyTo(new Address($by->getEmail(), $by->getName()))
            ->subject($this->translator->trans('invitation.mail_subject', ['name' => $by->getName(), 'crew' => $invitation->getCrew()->getName()]))
            ->textTemplate('mail/invitation.txt.twig')
            ->context(['invitation' => $invitation, 'by' => $by, 'link' => $link, 'note' => trim($note)]);

        return ['link' => $link, 'sent' => $this->mail->send($message)];
    }

    public function find(string $token): ?Invitation
    {
        $invitation = $this->entityManager->getRepository(Invitation::class)->findOneBy(['tokenHash' => Invitation::hash($token)]);

        return null !== $invitation && $invitation->getExpiresAt() > $this->clock->now() ? $invitation : null;
    }

    /** Never takes anything away: somebody who already has a higher role there keeps it. */
    public function accept(Invitation $invitation, User $user): void
    {
        $membership = $user->getMembershipIn($invitation->getCrew());
        if (null === $membership) {
            CrewMembership::of($user, $invitation->getCrew(), $invitation->getRole());
        } elseif (MembershipSource::Manual === $membership->getSource() && !$membership->getRole()->includes($invitation->getRole())) {
            $membership->setRole($invitation->getRole());
        }

        $contact = $invitation->getContact();
        if (null !== $contact && null === $contact->getAccount()) {
            $contact->setAccount($user);
        }

        $this->entityManager->persist($user);
        $this->entityManager->remove($invitation);
        $this->entityManager->flush();
        // Somebody who worked with the crew without an account: what they were put on is theirs now.
        $this->assignments->handOver();
    }

    /** Names and addresses of people who never came aren't kept for ever. */
    private function forgetOldOnes(): void
    {
        $this->entityManager->createQuery('DELETE FROM '.Invitation::class.' i WHERE i.expiresAt < :then')
            ->execute(['then' => $this->clock->now()->modify(self::FORGET_AFTER)]);
    }
}
