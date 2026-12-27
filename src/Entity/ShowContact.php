<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_show_contact', fields: ['show', 'contact'])]
#[UniqueEntity(fields: ['show', 'contact'], message: 'show_contact.exists')]
class ShowContact extends ContactLink
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Show $show;

    public function __construct(Show $show, ?Contact $contact = null)
    {
        parent::__construct($contact);
        $this->show = $show;
    }

    public function getShow(): Show
    {
        return $this->show;
    }

    public function getPlace(): Show
    {
        return $this->show;
    }
}
