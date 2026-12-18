<?php

namespace App\MessageHandler;

use App\Booking\Slot;
use App\Mail\AppointmentMailer;
use App\Message\SendConfirmation;
use App\Repository\AppointmentRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendConfirmationHandler
{
    public function __construct(
        private AppointmentRepository $appointments,
        private AppointmentMailer $mailer,
    ) {
    }

    /**
     * Sans rendez-vous à confirmer, le handler se termine sans erreur : réessayer ne servirait à rien.
     */
    public function __invoke(SendConfirmation $message): void
    {
        $appointment = $this->appointments->findUpcoming($message->appointmentId);
        if (null === $appointment || $appointment->isCancelled()) {
            return;
        }

        $slot = new Slot($appointment->getStartsAt());
        $this->mailer->send($appointment, 'confirmation', \sprintf('Votre rendez-vous du %s à %s', $slot->date(), $slot->time()));
    }
}
