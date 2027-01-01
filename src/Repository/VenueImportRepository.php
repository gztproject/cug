<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\VenueImport;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;

/** @extends ServiceEntityRepository<VenueImport> */
class VenueImportRepository extends ServiceEntityRepository
{
    public const string UPLOAD_LIFETIME = '1 day';
    /** Long enough for somebody who lets Claude look up a whole tour and goes on tour before they look at it. */
    public const string HAND_IN_LIFETIME = '30 days';
    /** For each user. A person has to look at each of them, so more would only pile up. */
    public const int MOST_HANDED_IN = 50;

    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct($registry, VenueImport::class);
    }

    /** A new upload takes the place of the last one, because whoever picks another file is done with that. */
    public function keepUpload(User $user, string $content): VenueImport
    {
        $this->getEntityManager()->createQuery('DELETE FROM App\Entity\VenueImport i WHERE i.user = :user AND i.handedInBy IS NULL')
            ->execute(['user' => $user]);

        return $this->keep(new VenueImport($user, $content, $this->clock->now()));
    }

    public function keepHandedIn(User $user, string $content, string $by, string $venueName): VenueImport
    {
        return $this->keep(new VenueImport($user, $content, $this->clock->now(), mb_substr($by, 0, 128), mb_substr($venueName, 0, 160)));
    }

    /** @return list<VenueImport> newest first */
    public function findHandedIn(User $user): array
    {
        /** @var list<VenueImport> $waiting */
        $waiting = $this->handedIn($user)->orderBy('i.createdAt', 'DESC')->addOrderBy('i.id', 'DESC')->getQuery()->getResult();

        return $waiting;
    }

    public function countHandedIn(User $user): int
    {
        return (int) $this->handedIn($user)->select('COUNT(i.id)')->getQuery()->getSingleScalarResult();
    }

    private function handedIn(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('i')
            ->where('i.user = :user')
            ->andWhere('i.handedInBy IS NOT NULL')
            ->andWhere('i.createdAt >= :oldest')
            ->setParameter('user', $user)
            ->setParameter('oldest', $this->clock->now()->modify('-'.self::HAND_IN_LIFETIME));
    }

    private function keep(VenueImport $import): VenueImport
    {
        $manager = $this->getEntityManager();
        $manager->createQuery('DELETE FROM App\Entity\VenueImport i WHERE (i.handedInBy IS NULL AND i.createdAt < :upload) OR i.createdAt < :handed_in')
            ->execute(['upload' => $this->clock->now()->modify('-'.self::UPLOAD_LIFETIME), 'handed_in' => $this->clock->now()->modify('-'.self::HAND_IN_LIFETIME)]);
        $manager->persist($import);
        $manager->flush();

        return $import;
    }
}
