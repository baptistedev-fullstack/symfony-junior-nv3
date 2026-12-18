<?php

namespace App\Booking;

use App\Entity\Appointment;
use App\Message\SendCancellation;
use App\Message\SendConfirmation;
use App\Message\SendReminder;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Enregistre ou annule un rendez-vous et met ses emails en file, dans une même transaction : tout est gardé, ou rien.
 *
 * La file est une table de la même base, écrite par la même connexion. Avec un autre transport (Redis, RabbitMQ),
 * les messages partiraient même si la transaction était annulée.
 */
final readonly class Booker
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Seul l'index unique de la base garantit un rendez-vous par créneau : deux demandes simultanées
     * peuvent toutes deux avoir lu le créneau comme libre.
     *
     * @throws SlotTaken l'EntityManager est alors fermé : ne plus lire ni écrire avec lui pendant cette requête
     */
    public function book(Slot $slot, BookingData $data): Appointment
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($slot, $data): Appointment {
                $now = DatePoint::createFromInterface($this->clock->now());
                $appointment = new Appointment((string) $data->name, (string) $data->email, $slot->startsAt, $now);
                $this->entityManager->persist($appointment);
                // Avant les messages : c'est la base qui donne l'identifiant.
                $this->entityManager->flush();

                $id = (int) $appointment->getId();
                $this->bus->dispatch(new SendConfirmation($id));

                $remindAt = $slot->startsAt->modify('-24 hours');
                if ($remindAt > $now) {
                    $this->bus->dispatch(new SendReminder($id), [DelayStamp::delayUntil($remindAt)]);
                }

                return $appointment;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Hors de la transaction : elle est déjà annulée.
            throw new SlotTaken('Ce créneau a déjà un rendez-vous.', previous: $e);
        }
    }

    /**
     * @return bool false si le rendez-vous était déjà annulé : rien ne change et aucun email n'est mis en file
     */
    public function cancel(Appointment $appointment): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($appointment): bool {
            // Relit la ligne et la verrouille (SELECT ... FOR UPDATE). De deux annulations simultanées, la seconde
            // attend ici la fin de la première, puis lit le rendez-vous déjà annulé.
            $this->entityManager->refresh($appointment, LockMode::PESSIMISTIC_WRITE);
            if (!$appointment->cancel(DatePoint::createFromInterface($this->clock->now()))) {
                return false;
            }

            $this->bus->dispatch(new SendCancellation((int) $appointment->getId()));

            return true;
        });
    }
}
