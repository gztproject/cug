<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_venue_contact', fields: ['venue', 'contact'])]
#[UniqueEntity(fields: ['venue', 'contact'], message: 'venue_contact.exists')]
class VenueContact extends ContactLink
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    public function __construct(Venue $venue, ?Contact $contact = null)
    {
        parent::__construct($contact);
        $this->venue = $venue;
    }

    public function getVenue(): Venue
    {
        return $this->venue;
    }

    public function getPlace(): Venue
    {
        return $this->venue;
    }
}
