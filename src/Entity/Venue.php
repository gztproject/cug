<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Archivable;
use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\ArchivableTrait;
use App\Entity\Trait\ScopedTrait;
use App\Entity\Trait\TrackedTrait;
use App\Enum\Confidence;
use App\Repository\VenueRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: VenueRepository::class)]
#[ORM\Index(name: 'idx_venue_name', fields: ['name'])]
class Venue implements Scoped, Tracked, Archivable
{
    use ArchivableTrait;
    use ScopedTrait;
    use TrackedTrait;

    public const DEFAULT_SPACE_NAME = 'Velika dvorana';

    /** How long a confirmation counts. */
    private const string CHECK_AGAIN_AFTER = '6 months';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    private string $name = '';

    /** Street and number. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $address = null;

    #[ORM\Column(length: 16, nullable: true)]
    #[Assert\Length(max: 16)]
    private ?string $postalCode = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $city = null;

    /** ISO 3166-1 alpha-2. */
    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $country = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: -90, max: 90)]
    private ?float $latitude = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: -180, max: 180)]
    private ?float $longitude = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Assert\Url(protocols: ['http', 'https'], requireTld: false)]
    private ?string $website = null;

    /** The house's own number, such as the office. People belong into contacts. */
    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $phone = null;

    /** The house's own address, for the same reason. */
    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Length(max: 180)]
    #[Assert\Email]
    private ?string $email = null;

    /** Getting in: load-in door, parking, lift, stairs. */
    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $access = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $remarks = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastCheckedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $lastCheckedBy = null;

    /** Since when it is confirmed that the crew that keeps this venue also owns or runs it. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $ownerConfirmedAt = null;

    /** @var Collection<int, Space> */
    #[ORM\OneToMany(targetEntity: Space::class, mappedBy: 'venue', cascade: ['persist'])]
    // An import makes several within one second.
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $spaces;

    /** @var Collection<int, VenueLink> */
    #[ORM\OneToMany(targetEntity: VenueLink::class, mappedBy: 'venue', cascade: ['persist'])]
    #[ORM\OrderBy(['title' => 'ASC'])]
    private Collection $links;

    /** @var Collection<int, VenueOrigin> the oldest first */
    #[ORM\OneToMany(targetEntity: VenueOrigin::class, mappedBy: 'venue', cascade: ['persist'])]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $origins;

    public function __construct(User $owner, Scope $scope)
    {
        $this->id = Uuid::v7();
        $this->owner = $owner;
        $this->setScope($scope);
        $this->spaces = new ArrayCollection();
        $this->spaces->add(new Space($this, self::DEFAULT_SPACE_NAME));
        $this->links = new ArrayCollection();
        $this->origins = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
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

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function setPostalCode(?string $postalCode): static
    {
        $this->postalCode = $postalCode;

        return $this;
    }

    /** The town with its postal code, as in the address on a letter. */
    public function getPostalTown(): ?string
    {
        return trim($this->postalCode.' '.$this->city) ?: null;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): static
    {
        $this->country = $country;

        return $this;
    }

    public function getLatitude(): ?float
    {
        return $this->latitude;
    }

    public function setLatitude(?float $latitude): static
    {
        $this->latitude = $latitude;

        return $this;
    }

    public function getLongitude(): ?float
    {
        return $this->longitude;
    }

    public function setLongitude(?float $longitude): static
    {
        $this->longitude = $longitude;

        return $this;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function setWebsite(?string $website): static
    {
        $this->website = $website;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getAccess(): ?string
    {
        return $this->access;
    }

    public function setAccess(?string $access): static
    {
        $this->access = $access;

        return $this;
    }

    public function getRemarks(): ?string
    {
        return $this->remarks;
    }

    public function setRemarks(?string $remarks): static
    {
        $this->remarks = $remarks;

        return $this;
    }

    public function getLastCheckedAt(): ?\DateTimeImmutable
    {
        return $this->lastCheckedAt;
    }

    public function getLastCheckedBy(): ?User
    {
        return $this->lastCheckedBy;
    }

    #[Assert\IsTrue(message: 'venue.coordinates_incomplete')]
    public function hasCompleteCoordinates(): bool
    {
        return (null === $this->latitude) === (null === $this->longitude);
    }

    /** Whether to ask "Is this still current?". Once somebody has confirmed it, nobody is asked for a while. */
    public function isDueForCheck(\DateTimeImmutable $now): bool
    {
        return null === $this->lastCheckedAt || $this->lastCheckedAt <= $now->modify('-'.self::CHECK_AGAIN_AFTER) || $this->isUncertain();
    }

    public function markChecked(\DateTimeImmutable $at, User $by): void
    {
        $this->lastCheckedAt = $at;
        $this->lastCheckedBy = $by;
    }

    /** The crew whose venue it is, if an administrator has confirmed one. */
    public function getOwningCrew(): ?Crew
    {
        return null === $this->ownerConfirmedAt ? null : $this->crew;
    }

    public function getOwnerConfirmedAt(): ?\DateTimeImmutable
    {
        return $this->ownerConfirmedAt;
    }

    /** Everyone sees a venue with an owner, because others have relied on it until now. */
    public function confirmOwner(Crew $crew, \DateTimeImmutable $at): void
    {
        $this->setScope(new Scope($crew, true));
        $this->ownerConfirmedAt = $at;
    }

    /** The crew goes on keeping the venue, like any other that added one. */
    public function releaseOwner(): void
    {
        $this->ownerConfirmedAt = null;
    }

    /** @return Collection<int, Space> */
    public function getSpaces(): Collection
    {
        return $this->spaces;
    }

    /** @return list<Space> */
    public function getActiveSpaces(): array
    {
        return array_values($this->spaces->filter(static fn (Space $space): bool => !$space->isArchived())->toArray());
    }

    public function addSpace(Space $space): void
    {
        $this->spaces->add($space);
    }

    /** @return Collection<int, VenueLink> */
    public function getLinks(): Collection
    {
        return $this->links;
    }

    public function addLink(VenueLink $link): void
    {
        $this->links->add($link);
    }

    /** @return Collection<int, VenueOrigin> */
    public function getOrigins(): Collection
    {
        return $this->origins;
    }

    public function getOrigin(Uuid $sourceId, Uuid $recordId): ?VenueOrigin
    {
        return $this->origins->findFirst(
            static fn (int $key, VenueOrigin $origin): bool => $origin->getSourceId()->equals($sourceId) && $origin->getRecordId()->equals($recordId),
        );
    }

    /** Finds or adds it. */
    public function originFrom(Uuid $sourceId, Uuid $recordId): VenueOrigin
    {
        $origin = $this->getOrigin($sourceId, $recordId);
        if (null === $origin) {
            $origin = new VenueOrigin($this, $sourceId, $recordId);
            $this->origins->add($origin);
        }

        return $origin;
    }

    /** Taken from a source that isn't sure itself, and nobody here has confirmed it since. */
    public function isUncertain(): bool
    {
        return $this->origins->exists(fn (int $key, VenueOrigin $origin): bool => Confidence::Low === $origin->getConfidence()
            && (null === $this->lastCheckedAt || $this->lastCheckedAt < $origin->getImportedAt()));
    }

    /** The pages keep quiet about spaces until a venue has more than one. */
    public function hasSeveralSpaces(): bool
    {
        return \count($this->getActiveSpaces()) > 1;
    }

    public function getActivityLabel(): string
    {
        return $this->name;
    }

    public function getActivityScope(): Scoped
    {
        return $this;
    }
}
