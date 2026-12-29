<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Enum\CalendarKind;
use App\Enum\CalendarProblem;
use App\Repository\ExternalCalendarRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A calendar that somebody else keeps, at Google for example, and shares with a crew. This site reads
 * it again and again; what is new in it waits as incoming events until whoever leads the crew decides.
 */
#[ORM\Entity(repositoryClass: ExternalCalendarRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_external_calendar_address', fields: ['crew', 'addressHash'])]
class ExternalCalendar implements Tracked
{
    use TrackedTrait;

    private const string EVERY = '+15 minutes';
    /** In minutes, for one that keeps failing. */
    private const int RAREST = 720;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Crew $crew;

    #[ORM\Column(length: 160)]
    #[Assert\Length(max: 160)]
    private string $name = '';

    /** Encrypted, because whoever has the address can read the calendar. See App\Incoming\CalendarAddress. */
    #[ORM\Column(type: 'text')]
    private string $sealedAddress = '';

    /** To notice the same calendar a second time. */
    #[ORM\Column(length: 64)]
    private string $addressHash = '';

    /** All of the address that is ever shown again. */
    #[ORM\Column(length: 255)]
    private string $host = '';

    #[ORM\Column(length: 10, enumType: CalendarKind::class)]
    private CalendarKind $kind = CalendarKind::Show;

    /** For a calendar of one show. Without one, confirming the first event adds a show with the calendar's name. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Show $show = null;

    /** Whether events begin when the crew has to be there, and not with the show. */
    #[ORM\Column(options: ['default' => false])]
    private bool $startsWithCall = false;

    // How reading it goes. None of it is what a person did, so it isn't in the activity log.

    #[ORM\Column]
    private \DateTimeImmutable $nextReadAt;

    /** The last time that it worked. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastReadAt = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $failures = 0;

    #[ORM\Column(length: 20, nullable: true, enumType: CalendarProblem::class)]
    private ?CalendarProblem $problem = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $etag = null;

    public function __construct(Crew $crew, \DateTimeImmutable $now)
    {
        $this->id = Uuid::v7();
        $this->crew = $crew;
        $this->nextReadAt = $now;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCrew(): Crew
    {
        return $this->crew;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getSealedAddress(): string
    {
        return $this->sealedAddress;
    }

    /** What was known about the calendar at the old address says nothing about this one. */
    public function moveTo(string $sealedAddress, string $addressHash, string $host, \DateTimeImmutable $now): void
    {
        $this->sealedAddress = $sealedAddress;
        $this->addressHash = $addressHash;
        $this->host = $host;
        $this->etag = null;
        $this->failures = 0;
        $this->problem = null;
        $this->nextReadAt = $now;
    }

    public function getAddressHash(): string
    {
        return $this->addressHash;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getKind(): CalendarKind
    {
        return $this->kind;
    }

    public function setKind(CalendarKind $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function isOfOneShow(): bool
    {
        return CalendarKind::Show === $this->kind;
    }

    public function getShow(): ?Show
    {
        return $this->show;
    }

    public function setShow(?Show $show): static
    {
        $this->show = $show;

        return $this;
    }

    public function isStartsWithCall(): bool
    {
        return $this->startsWithCall;
    }

    public function setStartsWithCall(bool $startsWithCall): static
    {
        $this->startsWithCall = $startsWithCall;

        return $this;
    }

    public function getNextReadAt(): \DateTimeImmutable
    {
        return $this->nextReadAt;
    }

    public function getLastReadAt(): ?\DateTimeImmutable
    {
        return $this->lastReadAt;
    }

    public function getProblem(): ?CalendarProblem
    {
        return $this->problem;
    }

    public function getEtag(): ?string
    {
        return $this->etag;
    }

    public function markRead(\DateTimeImmutable $at, ?string $etag): void
    {
        $this->lastReadAt = $at;
        $this->nextReadAt = $at->modify(self::EVERY);
        $this->failures = 0;
        $this->problem = null;
        $this->etag = null === $etag || \strlen($etag) > 255 ? null : $etag;
    }

    /** The longer it goes on, the less often it is tried. */
    public function markFailed(\DateTimeImmutable $at, CalendarProblem $problem): void
    {
        $this->problem = $problem;
        $this->nextReadAt = $at->modify(\sprintf('+%d minutes', min(self::RAREST, 15 * 2 ** min(10, $this->failures))));
        ++$this->failures;
    }

    /** It may be called after a show that not everybody knows about. */
    public function getActivityLabel(): ?string
    {
        return null;
    }

    public function getActivityScope(): ?Scoped
    {
        return null;
    }
}
