<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Enum\CrewRole;
use App\Enum\NoticeChannel;
use App\Enum\NoticeKind;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Two users may have the same email address: an account from the identity provider
 * is never joined to a local one just because the addresses match. Among accounts
 * with a local password the address is unique (the partial index below).
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[ORM\UniqueConstraint(name: 'uniq_user_oidc_identity', fields: ['oidcIssuer', 'oidcSubject'])]
#[ORM\UniqueConstraint(name: 'uniq_user_local_email', fields: ['email'], options: ['where' => '(password_hash IS NOT NULL)'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface, Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $name = '';

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email = '';

    /**
     * Of the whole site: may switch to the administrator view, see App\Security\AdminView. Without it,
     * such a user is like any other.
     */
    #[ORM\Column]
    private bool $admin = false;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(nullable: true)]
    private ?string $passwordHash = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $oidcIssuer = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $oidcSubject = null;

    /** Null: follow the browser. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $locale = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    /** Part of the address of their picture, see App\Entity\Avatar. Null: they have none. */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $avatarKey = null;

    /**
     * Only where the person chose something else than what App\Enum\NoticeKind has by default,
     * so that a default can change later for everybody who never touched it.
     *
     * @var array<string, array<string, bool>> kind => channel => whether they want it
     */
    #[ORM\Column(type: 'json', options: ['default' => '[]'])]
    private array $notices = [];

    /** @var Collection<int, CrewMembership> */
    #[ORM\OneToMany(targetEntity: CrewMembership::class, mappedBy: 'user', cascade: ['persist'], orphanRemoval: true)]
    private Collection $memberships;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->memberships = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->name;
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

    /** For the badge when there is no picture: of the first and the last word. */
    public function getInitials(): string
    {
        preg_match_all('/(?<![\p{L}\p{M}\p{N}\'’-])[\p{L}\p{N}]/u', $this->name, $starts);
        $letters = $starts[0];

        return [] === $letters ? '?' : mb_strtoupper($letters[0].(\count($letters) > 1 ? end($letters) : ''));
    }

    public function getAvatarKey(): ?string
    {
        return $this->avatarKey;
    }

    public function setAvatarKey(?string $avatarKey): void
    {
        $this->avatarKey = $avatarKey;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function setAdmin(bool $admin): static
    {
        $this->admin = $admin;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getPasswordHash(): ?string
    {
        return $this->passwordHash;
    }

    public function setPasswordHash(?string $passwordHash): static
    {
        $this->passwordHash = $passwordHash;

        return $this;
    }

    public function getOidcIssuer(): ?string
    {
        return $this->oidcIssuer;
    }

    public function getOidcSubject(): ?string
    {
        return $this->oidcSubject;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function wantsNotice(NoticeKind $kind, NoticeChannel $channel): bool
    {
        return $this->notices[$kind->value][$channel->value] ?? $kind->isOnByDefault($channel);
    }

    public function chooseNotice(NoticeKind $kind, NoticeChannel $channel, bool $wanted): static
    {
        $notices = $this->notices;
        unset($notices[$kind->value][$channel->value]);
        if ($wanted !== $kind->isOnByDefault($channel)) {
            $notices[$kind->value][$channel->value] = $wanted;
        }
        // Sorted, or the same choices in another order would count as a change.
        $notices = array_filter($notices, static fn (array $channels): bool => [] !== $channels);
        ksort($notices);
        array_walk($notices, static function (array &$channels): void { ksort($channels); });
        $this->notices = $notices;

        return $this;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(?\DateTimeImmutable $lastLoginAt): static
    {
        $this->lastLoginAt = $lastLoginAt;

        return $this;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function linkOidc(string $issuer, string $subject): void
    {
        $this->oidcIssuer = $issuer;
        $this->oidcSubject = $subject;
    }

    public function unlinkOidc(): void
    {
        $this->oidcIssuer = null;
        $this->oidcSubject = null;
    }

    public function isLinkedToOidc(): bool
    {
        return null !== $this->oidcSubject;
    }

    /** @return Collection<int, CrewMembership> */
    public function getMemberships(): Collection
    {
        return $this->memberships;
    }

    /** @return list<Crew> those of the user's crews that have turned the calendar on */
    public function getCalendarCrews(): array
    {
        return array_values(array_filter($this->getCrews(), static fn (Crew $crew): bool => $crew->isCalendarEnabled()));
    }

    /** @return list<Crew> with a calendar, that this user leads: they decide what goes into it */
    public function getLedCalendarCrews(): array
    {
        return array_values(array_filter($this->getCalendarCrews(), $this->isAdministratorOf(...)));
    }

    public function getMembershipIn(Crew $crew): ?CrewMembership
    {
        return $this->memberships->findFirst(
            static fn (int $key, CrewMembership $membership): bool => $membership->getCrew()->getId()->equals($crew->getId()),
        );
    }

    public function isMemberOf(Crew $crew): bool
    {
        return null !== $this->getMembershipIn($crew);
    }

    public function isEditorOf(Crew $crew): bool
    {
        return true === $this->getMembershipIn($crew)?->getRole()->includes(CrewRole::Editor);
    }

    /** Looks after the people in this crew. Not the same as an administrator of the site. */
    public function isAdministratorOf(Crew $crew): bool
    {
        return true === $this->getMembershipIn($crew)?->getRole()->includes(CrewRole::Administrator);
    }

    /** Somebody without a crew can't use the site, see App\EventListener\RequireCrewListener. */
    public function hasCrew(): bool
    {
        return !$this->memberships->isEmpty();
    }

    /** @return list<Crew> where the user has at least this role */
    public function getCrews(?CrewRole $role = null): array
    {
        $crews = [];
        foreach ($this->memberships as $membership) {
            if (null === $role || $membership->getRole()->includes($role)) {
                $crews[] = $membership->getCrew();
            }
        }
        usort($crews, static fn (Crew $a, Crew $b): int => strcasecmp($a->getName(), $b->getName()));

        return $crews;
    }

    /** The public id, not the email address: addresses change and need not be unique. */
    public function getUserIdentifier(): string
    {
        return $this->id->toRfc4122();
    }

    public function getRoles(): array
    {
        return $this->admin ? ['ROLE_USER', 'ROLE_ADMIN'] : ['ROLE_USER'];
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // Nothing sensitive is kept on the object. Goes away with Symfony 8.
    }

    /**
     * Viewers may keep records of their own, but putting something in front of
     * everybody takes an editor.
     */
    public function mayShareWithEveryone(): bool
    {
        return [] !== $this->getCrews(CrewRole::Editor);
    }

    /** Signs a user out elsewhere once their password, admin right or access changes. */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $user->active
            && $this->id->equals($user->id)
            && $this->admin === $user->admin
            && self::passwordFingerprint($this->passwordHash) === self::passwordFingerprint($user->passwordHash);
    }

    /**
     * Keeps the password hash and related records out of the session.
     *
     * @return array{id: string, admin: bool, password: ?string}
     */
    public function __serialize(): array
    {
        return [
            'id' => $this->id->toRfc4122(),
            'admin' => $this->admin,
            'password' => self::passwordFingerprint($this->passwordHash),
        ];
    }

    /** @param array{id: string, admin: bool, password: ?string} $data */
    public function __unserialize(array $data): void
    {
        $this->id = Uuid::fromString($data['id']);
        $this->admin = $data['admin'];
        $this->passwordHash = $data['password'];
        $this->memberships = new ArrayCollection();
    }

    public function getActivityLabel(): string
    {
        return $this->name;
    }

    public function getActivityScope(): ?Scoped
    {
        return null;
    }

    private static function passwordFingerprint(?string $hash): ?string
    {
        return null === $hash || str_starts_with($hash, 'fp:') ? $hash : 'fp:'.hash('xxh3', $hash);
    }
}
