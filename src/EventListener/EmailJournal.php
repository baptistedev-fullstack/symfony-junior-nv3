<?php

namespace App\EventListener;

use App\Message\AppointmentMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\HandlerFailureEvent;
use Symfony\Component\Messenger\Event\HandlerStartingEvent;
use Symfony\Component\Messenger\Event\HandlerSuccessEvent;
use Symfony\Component\Messenger\Exception\RecoverableExceptionInterface;

/**
 * Écrit ce que devient chaque message : son type, l'identifiant du rendez-vous et la durée.
 * Jamais le nom, l'adresse ni le lien : un journal se copie et se garde longtemps.
 *
 * Niveau « notice » : le worker l'affiche avec l'option -v.
 */
final class EmailJournal
{
    /** Le worker traite un message à la fois : une seule heure de début suffit. */
    private float $startedAt = 0;

    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    #[AsEventListener]
    public function onStart(HandlerStartingEvent $event): void
    {
        $this->startedAt = microtime(true);
    }

    #[AsEventListener]
    public function onSuccess(HandlerSuccessEvent $event): void
    {
        // « traité » et non « envoyé » : un email devenu inutile n'est pas envoyé.
        $this->write('notice', $event->envelope, 'traité en');
    }

    #[AsEventListener]
    public function onFailure(HandlerFailureEvent $event): void
    {
        // Retenu par la limite d'envoi : ce n'est pas une panne.
        if ($event->exception instanceof RecoverableExceptionInterface) {
            $this->write('notice', $event->envelope, 'remis à plus tard après');
        } else {
            $this->write('warning', $event->envelope, 'échec après');
        }
    }

    private function write(string $level, Envelope $envelope, string $outcome): void
    {
        $message = $envelope->getMessage();
        if (!$message instanceof AppointmentMessage) {
            return;
        }

        $this->logger->log($level, '{type}, rendez-vous {appointment} : '.$outcome.' {duration} ms.', [
            'type' => (new \ReflectionClass($message))->getShortName(),
            'appointment' => $message->appointmentId,
            'duration' => (int) round((microtime(true) - $this->startedAt) * 1000),
        ]);
    }
}
