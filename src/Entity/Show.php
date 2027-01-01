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
use App\Enum\ShowStatus;
use App\Repository\ShowRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A production. Where and when it played are its performances.
 *
 * Or something that happens once, mostly of others: a concert in the house that the crew works at. Nobody thinks of
 * that as a show, so it is in no list of shows. It has one performance, and that one's page is all there is to see.
 */
#[ORM\Entity(repositoryClass: ShowRepository::class)]
#[ORM\Index(name: 'idx_show_title', fields: ['title'])]
class Show implements Scoped, Tracked, Archivable
{
    use ArchivableTrait;
    use ScopedTrait;
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    private string $title = '';

    /** The theatre or group whose show it is, not the crew that lights it. */
    #[ORM\Column(length: 160, nullable: true)]
    #[Assert\Length(max: 160)]
    private ?string $company = null;

    #[ORM\Column(length: 10, enumType: ShowStatus::class)]
    private ShowStatus $status = ShowStatus::Planned;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $description = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $remarks = null;

    public function __construct(
        User $owner,
        Scope $scope,
        /** Whether it is an event with one date, and not a show. */
        #[ORM\Column(options: ['default' => false])]
        private bool $oneOff = false,
    ) {
        $this->id = Uuid::v7();
        $this->owner = $owner;
        $this->setScope($scope);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function isOneOff(): bool
    {
        return $this->oneOff;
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

    public function getCompany(): ?string
    {
        return $this->company;
    }

    public function setCompany(?string $company): static
    {
        $this->company = $company;

        return $this;
    }

    public function getStatus(): ShowStatus
    {
        return $this->status;
    }

    public function setStatus(ShowStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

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

    public function getActivityLabel(): string
    {
        return $this->title;
    }

    public function getActivityScope(): Scoped
    {
        return $this;
    }
}
