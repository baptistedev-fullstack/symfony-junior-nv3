<?php

namespace App\Tests;

use App\Entity\Appointment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\DatePoint;

/**
 * Crée des rendez-vous enregistrés en base ; à utiliser dans un KernelTestCase démarré.
 */
trait AppointmentTrait
{
    /**
     * @param string $startsAt Heure UTC, par exemple « 2027-01-05 08:00 » pour 9 h à Paris en hiver
     */
    private function createAppointment(string $startsAt = '2027-01-05 08:00', bool $cancelled = false): Appointment
    {
        $createdAt = new DatePoint('2027-01-04 10:00 UTC');
        $appointment = new Appointment('Camille Martin', 'camille@example.com', new DatePoint($startsAt.' UTC'), $createdAt);
        if ($cancelled) {
            $appointment->cancel($createdAt->modify('+1 hour'));
        }

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($appointment);
        $entityManager->flush();

        return $appointment;
    }

    /**
     * Relit la base : sans clear(), Doctrine rendrait l'objet déjà en mémoire.
     */
    private function findAppointment(int $id): ?Appointment
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(Appointment::class, $id);
    }

    /**
     * Les compteurs des deux limiteurs (réservations et emails) survivent d'un test à l'autre : ils sont dans le cache, pas dans la base.
     */
    private function clearRateLimits(): void
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
    }
}
