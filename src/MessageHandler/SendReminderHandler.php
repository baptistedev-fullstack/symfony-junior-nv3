<?php

namespace App\MessageHandler;

use App\Booking\Slot;
use App\Mail\AppointmentMailer;
use App\Message\SendReminder;
use App\Repository\AppointmentRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendReminderHandler
{
    public function __construct(
        private AppointmentRepository $appointments,
        private AppointmentMailer $mailer,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SendReminder $message): void
    {
        $appointment = $this->appointments->findUpcoming($message->appointmentId);
        // Une annulation ne retire pas le rappel de la file : il y attend, et c'est ici qu'il est abandonné.
        if (null === $appointment || $appointment->isCancelled()) {
            return;
        }

        $slot = new Slot($appointment->getStartsAt());
        $this->mailer->send($appointment, 'reminder', \sprintf('Rappel : rendez-vous %s à %s', $this->day($slot), $slot->time()));
    }

    /**
     * Calculé à l'envoi : après une panne, le rappel peut partir le jour même.
     */
    private function day(Slot $slot): string
    {
        $today = $this->clock->now()->setTimezone(new \DateTimeZone(Slot::TIME_ZONE));

        return match ($slot->local()->format('Y-m-d')) {
            $today->format('Y-m-d') => 'aujourd\'hui',
            $today->modify('+1 day')->format('Y-m-d') => 'demain',
            default => 'le '.$slot->date(),
        };
    }
}
