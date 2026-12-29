<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Sharing;

use App\Entity\Attachment;
use App\Entity\ContactLink;
use App\Entity\Invitation;
use App\Entity\Show;
use App\Entity\Venue;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** What somebody sends about a show or a venue to a person outside: a rider to the venue, or a venue to a colleague. */
final class Letter
{
    /** Together. In a letter files grow by a third, and most mailboxes refuse more than 25 MB. */
    public const int MAX_SIZE = 15_000_000;
    /** A photo goes out as a smaller copy, whose size isn't known before. */
    private const int PHOTO_SIZE = 1_000_000;

    #[Assert\NotBlank]
    #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]
    #[Assert\Length(max: 180)]
    public ?string $to = null;

    #[Assert\Length(max: 1000)]
    #[Assert\Regex(Invitation::WEB_ADDRESS, message: 'invitation.no_web_address', match: false)]
    public ?string $note = null;

    /** @var list<string> */
    public array $parts = [];

    /** @var list<Attachment> */
    public array $files = [];

    /** @var list<ContactLink> */
    public array $contacts = [];

    public bool $copy = true;

    /** That the sender may share this, and answers for it. */
    #[Assert\IsTrue(message: 'letter.not_agreed')]
    public bool $agreed = false;

    /** @param string $language of the headings in the letter. What people wrote stays as it is. */
    public function __construct(
        public readonly Show|Venue $about,
        public string $language,
    ) {
    }

    public static function sizeOf(Attachment $file): int
    {
        return $file->isPhoto() ? self::PHOTO_SIZE : $file->getLatestRevision()->getSize();
    }

    #[Assert\Callback]
    public function checkFiles(ExecutionContextInterface $context): void
    {
        if (array_sum(array_map(self::sizeOf(...), $this->files)) > self::MAX_SIZE) {
            $context->buildViolation('letter.too_big')->setParameter('{{ limit }}', (string) (self::MAX_SIZE / 1_000_000))->atPath('files')->addViolation();
        }
    }

    /** The address of a venue can be all that somebody needs. The title of a show can't. */
    #[Assert\Callback]
    public function checkContent(ExecutionContextInterface $context): void
    {
        if ($this->about instanceof Show && [] === $this->parts && [] === $this->files && [] === $this->contacts) {
            $context->buildViolation('letter.nothing_chosen')->addViolation();
        }
    }
}
