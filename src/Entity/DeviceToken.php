<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Which device a refresh token was given to, by the random ids that the OAuth server keeps. The
 * tokens themselves are nowhere in the database.
 *
 * Each one is exchanged for the next. Used ones stay: if one turns up again although its successor
 * is in use, somebody copied it.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_device_token_access_token', fields: ['accessToken'])]
class DeviceToken
{
    #[ORM\Id]
    #[ORM\Column(length: 80)]
    private string $refreshToken;

    /** The access token that came with it. */
    #[ORM\Column(length: 80)]
    private string $accessToken;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ConnectedDevice $device;

    /** The one it was exchanged for. None on the first. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'previous_refresh_token', referencedColumnName: 'refresh_token', nullable: true, onDelete: 'SET NULL')]
    private ?self $previous;

    #[ORM\Column]
    private \DateTimeImmutable $issuedAt;

    /** First use of either token, which proves that the answer with them arrived. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $confirmedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $replacedAt = null;

    public function __construct(string $refreshToken, string $accessToken, ConnectedDevice $device, ?self $previous, \DateTimeImmutable $at)
    {
        $this->refreshToken = $refreshToken;
        $this->accessToken = $accessToken;
        $this->device = $device;
        $this->previous = $previous;
        $this->issuedAt = $at;
    }

    public function getRefreshToken(): string
    {
        return $this->refreshToken;
    }

    public function getAccessToken(): string
    {
        return $this->accessToken;
    }

    public function getDevice(): ConnectedDevice
    {
        return $this->device;
    }

    public function getIssuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getPrevious(): ?self
    {
        return $this->previous;
    }

    public function getConfirmedAt(): ?\DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function confirmed(\DateTimeImmutable $at): void
    {
        $this->confirmedAt ??= $at;
    }

    public function getReplacedAt(): ?\DateTimeImmutable
    {
        return $this->replacedAt;
    }

    public function replaced(\DateTimeImmutable $at): void
    {
        $this->replacedAt ??= $at;
        $this->confirmed($at);
    }
}
