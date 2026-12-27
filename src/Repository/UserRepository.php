<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<User> */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /** An account with a local password. Others can have the same address, see User. */
    public function findLocalByEmail(string $email): ?User
    {
        $user = $this->createQueryBuilder('u')
            ->where('u.email = :email')
            ->andWhere('u.passwordHash IS NOT NULL')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getQuery()
            ->getOneOrNullResult();

        return $user instanceof User ? $user : null;
    }

    public function findByOidcIdentity(string $issuer, string $subject): ?User
    {
        return $this->findOneBy(['oidcIssuer' => $issuer, 'oidcSubject' => $subject]);
    }

    /** Somebody has to be left who can look after users. */
    public function hasOtherActiveAdmin(User $user): bool
    {
        return 0 < (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->where('u.admin = true')
            ->andWhere('u.active = true')
            ->andWhere('u.id <> :id')
            ->setParameter('id', $user->getId()->toRfc4122())
            ->getQuery()
            ->getSingleScalarResult();
    }
}
