<?php

namespace App\Repository;

use App\Entity\Appointment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\DatePoint;

/**
 * @extends ServiceEntityRepository<Appointment>
 */
class AppointmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Appointment::class);
    }

    /**
     * Débuts des rendez-vous actifs, de $from (inclus) à $to (exclu), du plus proche au plus lointain.
     *
     * @return list<DatePoint>
     */
    public function takenStarts(DatePoint $from, DatePoint $to): array
    {
        // La base garde l'heure UTC : des bornes données à l'heure de Paris seraient écrites telles quelles, décalées d'une ou deux heures.
        $utc = new \DateTimeZone('UTC');
        $from = $from->setTimezone($utc);
        $to = $to->setTimezone($utc);

        /** @var list<array{startsAt: DatePoint}> $rows */
        $rows = $this->createQueryBuilder('a')
            ->select('a.startsAt')
            ->andWhere('a.cancelledAt IS NULL')
            ->andWhere('a.startsAt >= :from')
            ->andWhere('a.startsAt < :to')
            ->setParameter('from', $from, 'date_point')
            ->setParameter('to', $to, 'date_point')
            ->orderBy('a.startsAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_column($rows, 'startsAt');
    }
}
