<?php

namespace App\MessageHandler;

use App\Mail\AppointmentMailer;
use App\Message\SendCancellation;
use App\Repository\AppointmentRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendCancellationHandler
{
    public function __construct(
        private AppointmentRepository $appointments,
        private AppointmentMailer $mailer,
    ) {
    }

    public function __invoke(SendCancellation $message): void
    {
        $appointment = $this->appointments->findUpcoming($message->appointmentId);
        // Le message ne vient que d'une annulation : un rendez-vous actif ici serait une erreur, et l'email mentirait.
        if (null === $appointment || !$appointment->isCancelled()) {
            return;
        }

        $this->mailer->send($appointment, 'cancellation', 'Rendez-vous annulé');
    }
}
