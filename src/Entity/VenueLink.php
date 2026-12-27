<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Enum\LinkKind;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/** A document about the venue that is on somebody else's site. Only the address is kept here; the server never opens it. */
#[ORM\Entity]
class VenueLink implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'links')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 200)]
    private string $title = '';

    #[ORM\Column(length: 2000)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 2000)]
    #[Assert\Url(protocols: ['http', 'https'], requireTld: false)]
    private string $url = '';

    #[ORM\Column(length: 10, enumType: LinkKind::class)]
    private LinkKind $kind = LinkKind::Other;

    /** Such as "pdf", as far as the source says. */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $format = null;

    public function __construct(Venue $venue)
    {
        $this->id = Uuid::v7();
        $this->venue = $venue;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getVenue(): Venue
    {
        return $this->venue;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function getKind(): LinkKind
    {
        return $this->kind;
    }

    public function setKind(LinkKind $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function getFormat(): ?string
    {
        return $this->format;
    }

    public function setFormat(?string $format): static
    {
        $this->format = $format;

        return $this;
    }

    public function getActivityLabel(): string
    {
        return \sprintf('%s, %s', $this->venue->getName(), $this->title);
    }

    public function getActivityScope(): Scoped
    {
        return $this->venue;
    }
}
