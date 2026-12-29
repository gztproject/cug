<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Crew;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\Visibility;
use App\Map\Place;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/** @extends ServiceEntityRepository<Venue> */
class VenueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ScopePolicy $policy)
    {
        parent::__construct($registry, Venue::class);
    }

    public const PAGE_SIZE = 50;

    /** @return list<Venue> one more than a page when there are more */
    public function findPage(User $user, bool $archived, int $page): array
    {
        $query = $this->createQueryBuilder('v')
            ->addSelect('crew', 's')
            ->leftJoin('v.crew', 'crew')
            ->leftJoin('v.spaces', 's')
            ->where($archived ? 'v.archivedAt IS NOT NULL' : 'v.archivedAt IS NULL')
            ->orderBy('v.name', 'ASC')
            ->addOrderBy('v.id', 'ASC');
        $this->policy->restrict($query, 'v', $user);

        $ids = (clone $query)
            ->resetDQLPart('join')
            ->select('v.id', 'v.name')
            ->setFirstResult(($page - 1) * self::PAGE_SIZE)
            ->setMaxResults(self::PAGE_SIZE + 1)
            ->getQuery()
            ->getSingleColumnResult();

        /** @var list<Venue> $venues */
        $venues = [] === $ids ? [] : $query
            ->andWhere('v.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        return $venues;
    }

    /** @return list<Venue> which everybody sees, because they have an owner */
    public function findOwnedBy(Crew $crew): array
    {
        /** @var list<Venue> $venues */
        $venues = $this->createQueryBuilder('v')
            ->where('v.crew = :crew')
            ->andWhere('v.ownerConfirmedAt IS NOT NULL')
            ->andWhere('v.archivedAt IS NULL')
            ->setParameter('crew', $crew)
            ->orderBy('v.name', 'ASC')
            ->getQuery()
            ->getResult();

        return $venues;
    }

    /** @return list<Place> venues with a location that the user can see, by name */
    public function findPlaces(User $user, \DateTimeImmutable $now): array
    {
        // Where a venue comes from is needed to tell whether somebody should check it.
        $query = $this->createQueryBuilder('v')
            ->leftJoin('v.origins', 'o')
            ->addSelect('o')
            ->where('v.archivedAt IS NULL')
            ->andWhere('v.latitude IS NOT NULL')
            ->orderBy('v.name', 'ASC');

        /** @var list<Venue> $venues */
        $venues = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();

        return array_map(static fn (Venue $venue): Place => Place::of($venue, $now), $venues);
    }

    /**
     * For what is near one venue. Only the square around it is read, and of each venue only what a point on the map
     * needs: Place::nearest() leaves out the corners.
     *
     * @return list<Place> those that the user can see, in no order
     */
    public function findPlacesAround(Place $centre, float $kilometres, User $user): array
    {
        // A degree of latitude is about 111 km everywhere. One of longitude gets shorter towards the poles.
        $north = $kilometres / 111.0;
        $east = $kilometres / (111.0 * max(0.01, cos(deg2rad($centre->latitude))));
        $query = $this->createQueryBuilder('v')
            ->select('v.id', 'v.name', 'v.city', 'v.latitude', 'v.longitude')
            ->where('v.archivedAt IS NULL')
            ->andWhere('v.latitude BETWEEN :south AND :north')
            ->andWhere('v.longitude BETWEEN :west AND :east')
            ->setParameter('south', $centre->latitude - $north)
            ->setParameter('north', $centre->latitude + $north)
            ->setParameter('west', $centre->longitude - $east)
            ->setParameter('east', $centre->longitude + $east);
        /** @var list<array{id: Uuid, name: string, city: ?string, latitude: float, longitude: float}> $rows */
        $rows = $this->policy->restrict($query, 'v', $user)->getQuery()->getArrayResult();

        return array_map(static fn (array $row): Place => new Place($row['id']->toRfc4122(), $row['name'], $row['city'], $row['latitude'], $row['longitude']), $rows);
    }

    public function countWithoutLocation(User $user): int
    {
        $query = $this->createQueryBuilder('v')->select('COUNT(v.id)')->where('v.archivedAt IS NULL')->andWhere('v.latitude IS NULL');

        return (int) $this->policy->restrict($query, 'v', $user)->getQuery()->getSingleScalarResult();
    }

    /** @return list<array{id: string, name: string, city: ?string, latitude: ?float, longitude: ?float}> all that the user can see, also archived ones */
    public function findComparable(User $user): array
    {
        $query = $this->createQueryBuilder('v')->select('v.id', 'v.name', 'v.city', 'v.latitude', 'v.longitude')->orderBy('v.createdAt', 'ASC')->addOrderBy('v.id', 'ASC');
        /** @var list<array{id: Uuid, name: string, city: ?string, latitude: ?float, longitude: ?float}> $rows */
        $rows = $this->policy->restrict($query, 'v', $user)->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => [...$row, 'id' => $row['id']->toRfc4122()], $rows);
    }

    /**
     * With everything that an exchange needs, in a few queries however many there are.
     *
     * @param list<string> $ids
     *
     * @return array<string, Venue> by id
     */
    public function findComplete(array $ids): array
    {
        $found = [];
        foreach (array_chunk($ids, 1000) as $some) {
            foreach (['spaces', 'links', 'origins'] as $part) {
                /** @var list<Venue> $venues */
                $venues = $this->createQueryBuilder('v')->addSelect('p')->leftJoin('v.'.$part, 'p')->where('v.id IN (:ids)')->setParameter('ids', $some)->getQuery()->getResult();
                foreach ($venues as $venue) {
                    $found[$venue->getId()->toRfc4122()] = $venue;
                }
            }
        }

        return $found;
    }

    /** @return list<Venue> with their spaces, by name */
    public function findAllVisibleTo(User $user): array
    {
        $query = $this->createQueryBuilder('v')
            ->addSelect('s')
            ->join('v.spaces', 's')
            ->where('v.archivedAt IS NULL')
            ->orderBy('v.name', 'ASC')
            ->addOrderBy('v.id', 'ASC')
            ->addOrderBy('s.createdAt', 'ASC')
            ->addOrderBy('s.id', 'ASC');

        /** @var list<Venue> $venues */
        $venues = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();

        return $venues;
    }

    /** @return list<Venue> with their spaces, by name: those that everybody in this crew can see */
    public function findAllVisibleToCrew(Crew $crew): array
    {
        /** @var list<Venue> $venues */
        $venues = $this->createQueryBuilder('v')
            ->addSelect('s')
            ->join('v.spaces', 's')
            ->where('v.archivedAt IS NULL')
            ->andWhere('v.visibility = :everyone OR v.crew = :crew')
            ->orderBy('v.name', 'ASC')
            ->addOrderBy('v.id', 'ASC')
            ->addOrderBy('s.createdAt', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->setParameter('everyone', Visibility::Everyone)
            ->setParameter('crew', $crew)
            ->getQuery()
            ->getResult();

        return $venues;
    }
}
