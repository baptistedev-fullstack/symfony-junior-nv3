<?php

namespace App\Repository;

use App\Entity\Appointment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;

/**
 * @extends ServiceEntityRepository<Appointment>
 */
class AppointmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct($registry, Appointment::class);
    }

    /**
     * Le rendez-vous, annulé ou non, ou null s'il est introuvable ou déjà commencé.
     */
    public function findUpcoming(int $id): ?Appointment
    {
        $appointment = $this->find($id);

        return null !== $appointment && $appointment->getStartsAt() > $this->clock->now() ? $appointment : null;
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
