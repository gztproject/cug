<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Contact;
use App\Entity\ContactLink;
use App\Entity\Crew;
use App\Entity\CrewMembership;
use App\Entity\Show;
use App\Entity\ShowContact;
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

    /** @return list<Contact> the ones for this person that the user can see */
    public function findOf(User $person, User $user): array
    {
        /** @var list<Contact> $contacts */
        $contacts = $this->visibleTo($user)->andWhere('c.account = :person')->setParameter('person', $person)->getQuery()->getResult();

        return $contacts;
    }

    /**
     * Who works with this crew without an account. Whoever leads it puts them on performances and answers for them.
     *
     * Not somebody who has an account in the crew by now: they are in it as themselves.
     *
     * @return array<string, Contact> by id, in the order of their names
     */
    public function findWorkingWith(Crew $crew): array
    {
        /** @var list<Contact> $contacts */
        $contacts = $this->createQueryBuilder('c')
            ->where('c.crew = :crew')
            ->andWhere('c.worksWithCrew = true')
            ->andWhere('c.account IS NULL OR NOT EXISTS (SELECT 1 FROM '.CrewMembership::class.' m WHERE m.user = c.account AND m.crew = :crew)')
            ->orderBy('c.name', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->setParameter('crew', $crew)
            ->getQuery()
            ->getResult();

        $people = [];
        foreach ($contacts as $contact) {
            $people[$contact->getId()->toRfc4122()] = $contact;
        }

        return $people;
    }

    /**
     * The people without an account in this user's crews who look like this user: the same address, or the same name.
     * Offered to them, so that what they were put on before they signed in becomes theirs.
     *
     * @return list<Contact>
     */
    public function findLikely(User $user): array
    {
        $crews = $user->getCalendarCrews();
        if ([] === $crews) {
            return [];
        }

        /** @var list<Contact> $contacts */
        $contacts = $this->createQueryBuilder('c')
            ->addSelect('crew')
            ->join('c.crew', 'crew')
            ->where('c.crew IN (:crews)')
            ->andWhere('c.worksWithCrew = true')
            ->andWhere('c.account IS NULL')
            ->andWhere('LOWER(c.email) = :email OR LOWER(c.name) = :name')
            ->orderBy('c.name', 'ASC')
            ->setParameter('crews', array_map(static fn (Crew $crew): string => $crew->getId()->toRfc4122(), $crews))
            ->setParameter('email', mb_strtolower($user->getEmail()))
            ->setParameter('name', mb_strtolower($user->getName()))
            ->getQuery()
            ->getResult();

        return $contacts;
    }

    /** @return list<Contact> the ones for members of the crew that the user can see, its own first */
    public function findOfMembers(Crew $crew, User $user): array
    {
        /** @var list<Contact> $contacts */
        $contacts = $this->visibleTo($user)
            ->join(CrewMembership::class, 'm', 'WITH', 'm.user = c.account AND m.crew = :crew')
            ->setParameter('crew', $crew)
            ->getQuery()
            ->getResult();
        usort($contacts, static fn (Contact $a, Contact $b): int => ($b->getCrew() === $crew) <=> ($a->getCrew() === $crew));

        return $contacts;
    }

    /** @return list<ContactLink> the contacts there that the user can see */
    public function findAt(Venue|Show $place, User $user): array
    {
        $query = $this->linksAt($place)
            ->addSelect('crew')
            ->leftJoin('c.crew', 'crew')
            ->orderBy('c.name', 'ASC');

        /** @var list<ContactLink> $links */
        $links = $this->policy->restrict($query, 'c', $user)->getQuery()->getResult();

        return $links;
    }

    /** @return list<ContactLink> every one, whoever keeps the contact */
    public function findAllAt(Venue|Show $place): array
    {
        /** @var list<ContactLink> $links */
        $links = $this->linksAt($place)->getQuery()->getResult();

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

    /** @return list<ShowContact> the shows of a contact that the user can see */
    public function findShowsOf(Contact $contact, User $user): array
    {
        $query = $this->getEntityManager()->createQueryBuilder()
            ->select('link', 'sh')
            ->from(ShowContact::class, 'link')
            ->join('link.show', 'sh')
            ->where('link.contact = :contact')
            ->setParameter('contact', $contact)
            ->orderBy('sh.title', 'ASC');

        /** @var list<ShowContact> $links */
        $links = $this->policy->restrict($query, 'sh', $user)->getQuery()->getResult();

        return $links;
    }

    private function linksAt(Venue|Show $place): QueryBuilder
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('link', 'c')
            ->from($place instanceof Venue ? VenueContact::class : ShowContact::class, 'link')
            ->join('link.contact', 'c')
            ->where($place instanceof Venue ? 'link.venue = :place' : 'link.show = :place')
            ->setParameter('place', $place);
    }
}
