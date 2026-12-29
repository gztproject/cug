<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Sharing;

use App\Entity\ActivityEntry;
use App\Entity\Attachment;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\ActivityAction;
use App\Enum\Visibility;
use App\Equipment\EquipmentTree;
use App\Repository\EquipmentItemRepository;
use App\Service\MailSender;
use App\Storage\FileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Mails a show or venue to a person outside. Everything is in the letter itself: a link would open a way
 * into the site for whoever gets hold of it.
 */
final readonly class LetterSender
{
    public function __construct(
        private MailSender $mail,
        private FileStorage $storage,
        private EquipmentItemRepository $equipment,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private Environment $twig,
        private TranslatorInterface $translator,
        private LocaleSwitcher $locale,
    ) {
    }

    /**
     * @param list<Performance> $performances the coming ones that $by can see
     *
     * @return bool whether the mail server took it
     */
    public function send(Letter $letter, User $by, array $performances = []): bool
    {
        $message = $this->locale->runWithLocale($letter->language, fn (): Email => $this->write($letter, $by, $performances));
        foreach ($letter->files as $file) {
            if (!$this->attach($message, $file)) {
                return false;
            }
        }
        if (!$this->mail->send($message)) {
            return false;
        }
        $this->remember($letter->about, $by);

        return true;
    }

    /** @param list<Performance> $performances */
    private function write(Letter $letter, User $by, array $performances): Email
    {
        $about = $letter->about;
        $isVenue = $about instanceof Venue;
        $text = $this->twig->render($isVenue ? 'mail/venue.txt.twig' : 'mail/show.txt.twig', [
            'letter' => $letter,
            'by' => $by,
            'performances' => $performances,
            'equipment' => EquipmentTree::of($isVenue && \in_array('equipment', $letter->parts, true) ? $this->equipment->findAtVenue($about) : []),
        ]);
        $message = new Email()
            ->to(new Address((string) $letter->to))
            ->replyTo(new Address($by->getEmail(), $by->getName()))
            ->subject($this->translator->trans('letter.mail_subject', ['what' => $isVenue ? $about->getName() : $about->getTitle(), 'name' => $by->getName()]))
            // What there is none of leaves its empty lines behind.
            ->text(trim((string) preg_replace("/\n\\s*\n\\s*\n+/", "\n\n", $text))."\n");

        return $letter->copy && $by->getEmail() !== $letter->to ? $message->cc(new Address($by->getEmail(), $by->getName())) : $message;
    }

    private function attach(Email $message, Attachment $file): bool
    {
        $revision = $file->getLatestRevision();
        if ($file->isPhoto()) {
            $photo = $this->storage->plainPhoto($revision->getStorageKey());
            if (null !== $photo) {
                $message->attach($photo, pathinfo($revision->getOriginalFilename(), \PATHINFO_FILENAME).'.jpg', 'image/jpeg');
            }

            return null !== $photo;
        }
        $path = $this->storage->path($revision->getStorageKey());
        if (!is_file($path)) {
            return false;
        }
        $message->attachFromPath($path, $revision->getOriginalFilename(), $revision->getMimeType());

        return true;
    }

    /** That it was sent and by whom, but not to whom: an outsider's address is nobody's business here. */
    private function remember(Show|Venue $about, User $by): void
    {
        $this->entityManager->persist(new ActivityEntry(
            $this->clock->now(),
            $by,
            ActivityAction::Sent,
            $about instanceof Venue ? 'Venue' : 'Show',
            $about->getId(),
            Visibility::Everyone === $about->getVisibility() ? mb_substr($about->getActivityLabel(), 0, 400) : null,
            $about->getCrew(),
        ));
        $this->entityManager->flush();
    }
}
