<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Assignment;
use App\Entity\Crew;
use App\Entity\Performance;
use App\Entity\User;
use App\Enum\Answer;
use App\Enum\PerformanceStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Assignment> */
class AssignmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Assignment::class);
    }

    /**
     * Only those of the crew that keeps the show now. Whether somebody may see them is for the caller to ask.
     *
     * @param list<Performance> $performances
     *
     * @return array<string, list<Assignment>> by the performance's id, people in the order of their names
     */
    public function findAt(array $performances): array
    {
        /** @var list<Assignment> $assignments */
        $assignments = $this->createQueryBuilder('a')
            ->addSelect('u', 'c')
            ->addSelect('COALESCE(u.name, c.name) AS HIDDEN personName')
            ->leftJoin('a.user', 'u')
            ->leftJoin('a.contact', 'c')
            ->join('a.performance', 'p')
            ->join('p.show', 'sh')
            ->where('a.performance IN (:performances)')
            ->andWhere('a.crew = sh.crew')
            ->orderBy('personName', 'ASC')
            ->addOrderBy('a.id', 'ASC')
            ->setParameter('performances', array_map(static fn (Performance $performance): string => $performance->getId()->toRfc4122(), $performances))
            ->getQuery()
            ->getResult();

        $found = [];
        foreach ($assignments as $assignment) {
            $found[$assignment->getPerformance()->getId()->toRfc4122()][] = $assignment;
        }

        return $found;
    }

    /**
     * Whose answer whoever leads the crew should hear about or go after: no answer yet, or a no.
     *
     * @param list<Crew> $crews that the user leads
     * @param User       $lead  whose own answers aren't among them: those they are asked for themselves
     *
     * @return list<Assignment> soonest first, from today on, without dates that are off
     */
    public function findToChase(array $crews, User $lead, \DateTimeImmutable $today, int $limit): array
    {
        if ([] === $crews) {
            return [];
        }

        /** @var list<Assignment> $assignments */
        $assignments = $this->createQueryBuilder('a')
            ->addSelect('u', 'c', 'p', 'sh', 's', 'v')
            ->addSelect('COALESCE(u.name, c.name) AS HIDDEN personName')
            ->leftJoin('a.user', 'u')
            ->leftJoin('a.contact', 'c')
            ->join('a.performance', 'p')
            ->join('p.show', 'sh')
            ->leftJoin('p.space', 's')
            ->leftJoin('s.venue', 'v')
            ->where('a.crew IN (:crews)')
            ->andWhere('a.crew = sh.crew')
            ->andWhere('a.answer <> :accepted')
            ->andWhere('a.user IS NULL OR a.user <> :lead')
            ->andWhere('p.archivedAt IS NULL')
            ->andWhere('sh.archivedAt IS NULL')
            ->andWhere('p.status <> :off')
            ->andWhere('p.startsOn >= :today OR p.endsOn >= :today')
            ->orderBy('p.startsOn', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->addOrderBy('personName', 'ASC')
            ->setParameter('crews', array_map(static fn (Crew $crew): string => $crew->getId()->toRfc4122(), $crews))
            ->setParameter('accepted', Answer::Accepted->value)
            ->setParameter('lead', $lead->getId()->toRfc4122())
            ->setParameter('off', PerformanceStatus::Cancelled->value)
            ->setParameter('today', $today, 'date_immutable')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $assignments;
    }

    /** @return list<Assignment> whose answer the person gave themselves and whoever leads the crew hasn't been told, see App\Push\AnswerNews */
    public function findUntoldAnswers(): array
    {
        /** @var list<Assignment> $assignments */
        $assignments = $this->createQueryBuilder('a')
            ->addSelect('u', 'p', 'sh')
            ->join('a.user', 'u')
            ->join('a.performance', 'p')
            ->join('p.show', 'sh')
            ->where('a.answerToldAt IS NULL')
            ->andWhere('a.answeredAt IS NOT NULL')
            ->orderBy('a.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $assignments;
    }

    /**
     * Somebody who worked with a crew without an account has one now, and is in that crew: what they were put on
     * is theirs from here on, with what was answered for them.
     *
     * Asked whenever a contact gets an account or a crew a member, and by the regular tasks for whatever way was forgotten.
     *
     * @return int how many assignments changed hands
     */
    public function handOver(): int
    {
        $connection = $this->getEntityManager()->getConnection();
        $theirs = 'FROM contact c JOIN crew_membership m ON m.user_id = c.account_id AND m.crew_id = c.crew_id WHERE a.contact_id = c.id AND a.crew_id = c.crew_id';
        // Where they were put on the same performance twice, once as each, the one with the account stays.
        $connection->executeStatement('DELETE FROM assignment a USING contact c, crew_membership m, assignment mine WHERE a.contact_id = c.id AND a.crew_id = c.crew_id AND m.user_id = c.account_id AND m.crew_id = c.crew_id AND mine.user_id = c.account_id AND mine.performance_id = a.performance_id AND mine.crew_id = a.crew_id');

        // Told again, because they were never told: an account is what notifications go to.
        return (int) $connection->executeStatement('UPDATE assignment a SET user_id = c.account_id, contact_id = NULL, announced_at = NULL '.$theirs);
    }

    /** @return list<Assignment> of people with an account who are expected on a performance that begins on this day and haven't been reminded */
    public function findToRemind(\DateTimeImmutable $day): array
    {
        /** @var list<Assignment> $assignments */
        $assignments = $this->soon()
            ->join('a.user', 'u')
            ->andWhere('a.remindedAt IS NULL')
            ->andWhere('a.answer <> :declined')
            ->andWhere('p.startsOn = :day')
            ->setParameter('declined', Answer::Declined->value)
            ->setParameter('day', $day, 'date_immutable')
            ->getQuery()
            ->getResult();

        return $assignments;
    }

    /** @return list<Assignment> of people who heard the question before this moment, haven't answered and haven't been told once more */
    public function findToNudge(\DateTimeImmutable $askedBefore, \DateTimeImmutable $today): array
    {
        /** @var list<Assignment> $assignments */
        $assignments = $this->soon()
            ->join('a.user', 'u')
            ->andWhere('a.answer = :asked')
            ->andWhere('a.nudgedAt IS NULL')
            ->andWhere('a.announcedAt <= :before')
            ->andWhere('COALESCE(p.endsOn, p.startsOn) >= :today')
            ->setParameter('asked', Answer::Asked->value)
            ->setParameter('before', $askedBefore, 'datetime_immutable')
            ->setParameter('today', $today, 'date_immutable')
            ->getQuery()
            ->getResult();

        return $assignments;
    }

    /**
     * @return list<Assignment> without an answer for something that begins between these days, asked before this moment,
     *                          of which whoever leads the crew hasn't been told. Also people without an account
     */
    public function findUnansweredSoon(\DateTimeImmutable $today, \DateTimeImmutable $until, \DateTimeImmutable $askedBefore): array
    {
        /** @var list<Assignment> $assignments */
        $assignments = $this->soon()
            ->leftJoin('a.user', 'u')
            ->leftJoin('a.contact', 'c')
            ->addSelect('c')
            ->andWhere('a.answer = :asked')
            ->andWhere('a.chasedAt IS NULL')
            ->andWhere('p.startsOn BETWEEN :today AND :until')
            // Nobody tells somebody without an account, so for them it counts from when they were put on it.
            ->andWhere('(a.user IS NOT NULL AND a.announcedAt <= :before) OR (a.user IS NULL AND a.createdAt <= :before)')
            ->setParameter('asked', Answer::Asked->value)
            ->setParameter('today', $today, 'date_immutable')
            ->setParameter('until', $until, 'date_immutable')
            ->setParameter('before', $askedBefore, 'datetime_immutable')
            ->getQuery()
            ->getResult();

        return $assignments;
    }

    public function findOneOf(User $user, Performance $performance): ?Assignment
    {
        return $this->findOneBy(['performance' => $performance, 'user' => $user, 'crew' => $performance->getShow()->getCrew()]);
    }

    /** With the performance and its show, soonest first. Whether a date still counts is asked of each, see Assignment::stillCounts(). */
    private function soon(): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->addSelect('u', 'p', 'sh')
            ->join('a.performance', 'p')
            ->join('p.show', 'sh')
            ->orderBy('p.startsOn', 'ASC')
            ->addOrderBy('a.id', 'ASC');
    }

    /** @return list<Assignment> that the person hasn't been told about, see App\Push\WorkNews */
    public function findUnannounced(): array
    {
        /** @var list<Assignment> $assignments */
        $assignments = $this->createQueryBuilder('a')
            ->addSelect('u', 'p', 'sh')
            ->join('a.user', 'u')
            ->join('a.performance', 'p')
            ->join('p.show', 'sh')
            ->where('a.announcedAt IS NULL')
            ->orderBy('a.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $assignments;
    }
}
