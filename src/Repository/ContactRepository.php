<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Contact;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueContact;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Contact> */
class ContactRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ScopePolicy $policy)
    {
        parent::__construct($registry, Contact::class);
    }

    public function visibleTo(User $user): QueryBuilder
    {
        $query = $this->createQueryBuilder('c')
            ->addSelect('crew')
            ->leftJoin('c.crew', 'crew')
            ->orderBy('c.name', 'ASC')
            ->addOrderBy('c.id', 'ASC');

        return $this->policy->restrict($query, 'c', $user);
    }

    /** @return list<Contact> */
    public function findAllVisibleTo(User $user): array
    {
        /** @var list<Contact> $contacts */
        $contacts = $this->visibleTo($user)->getQuery()->getResult();

        return $contacts;
    }

    /** @return list<VenueContact> */
    public function findAtVenue(Venue $venue, User $user): array
    {
        $query = $this->getEntityManager()->createQueryBuilder()
            ->select('link', 'c', 'crew')
            ->from(VenueContact::class, 'link')
            ->join('link.contact', 'c')
            ->leftJoin('c.crew', 'crew')
            ->where('link.venue = :venue')
            ->setParameter('venue', $venue)
            ->orderBy('c.name', 'ASC');

        /** @var list<VenueContact> $links */
        $links = $this->policy->restrict($query, 'c', $user)->getQuery()->getResult();

        return $links;
    }

    /** @return list<VenueContact> the venues of a contact that the user can see */
    public function findVenuesOf(Contact $contact, User $user): array
    {
        $query = $this->getEntityManager()->createQueryBuilder()
            ->select('link', 'v')
            ->from(VenueContact::class, 'link')
            ->join('link.venue', 'v')
            ->where('link.contact = :contact')
            ->setParameter('contact', $contact)
            ->orderBy('v.name', 'ASC');

        /** @var list<VenueContact> $links */
        $links = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();

        return $links;
    }
}
