<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\ScopedTrait;
use App\Entity\Trait\TrackedTrait;
use App\Repository\ContactRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Personal data. Deleting a contact leaves nothing about the person behind, including in the activity log. */
#[ORM\Entity(repositoryClass: ContactRepository::class)]
#[ORM\Index(name: 'idx_contact_name', fields: ['name'])]
class Contact implements Scoped, Tracked
{
    use ScopedTrait;
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    private string $name = '';

    #[ORM\Column(length: 160, nullable: true)]
    #[Assert\Length(max: 160)]
    private ?string $organisation = null;

    #[ORM\Column(length: 60, nullable: true)]
    #[Assert\Length(max: 60)]
    private ?string $phone = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $remarks = null;

    /** The same person as a user, if somebody has said so. Several crews may each have a contact for them. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $account = null;

    /**
     * Works with the crew that keeps this contact, without an account. Whoever leads the crew puts them on
     * performances and answers for them.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $worksWithCrew = false;

    public function __construct(User $owner, Scope $scope)
    {
        $this->id = Uuid::v7();
        $this->owner = $owner;
        $this->setScope($scope);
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

    public function getOrganisation(): ?string
    {
        return $this->organisation;
    }

    public function setOrganisation(?string $organisation): static
    {
        $this->organisation = $organisation;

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

    public function getRemarks(): ?string
    {
        return $this->remarks;
    }

    public function setRemarks(?string $remarks): static
    {
        $this->remarks = $remarks;

        return $this;
    }

    public function getAccount(): ?User
    {
        return $this->account;
    }

    public function setAccount(?User $account): static
    {
        $this->account = $account;

        return $this;
    }

    public function worksWithCrew(): bool
    {
        return $this->worksWithCrew;
    }

    public function setWorksWithCrew(bool $worksWithCrew): static
    {
        $this->worksWithCrew = $worksWithCrew;

        return $this;
    }

    #[Assert\Callback]
    public function checkWhomTheyWorkWith(ExecutionContextInterface $context): void
    {
        if ($this->worksWithCrew && null === $this->getCrew()) {
            $context->buildViolation('contact.works_needs_crew')->atPath('worksWithCrew')->addViolation();
        }
    }

    public function getActivityLabel(): ?string
    {
        return null;
    }

    public function getActivityScope(): Scoped
    {
        return $this;
    }
}
