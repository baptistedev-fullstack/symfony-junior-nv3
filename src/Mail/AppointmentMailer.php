<?php

namespace App\Mail;

use App\Booking\CancellationLink;
use App\Booking\Slot;
use App\Entity\Appointment;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;

/**
 * Envoie un email à la personne qui a le rendez-vous. C'est le seul endroit qui connaît la limite d'envoi.
 */
final readonly class AppointmentMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private CancellationLink $cancellationLink,
    ) {
    }

    /**
     * @param string $template Nom du gabarit dans templates/email, sans extension : les versions HTML et texte sont envoyées ensemble
     *
     * @throws RecoverableMessageHandlingException La limite est atteinte : le message repart dans la file
     * @throws EmailNotSent                        L'envoi a échoué : Messenger fera une nouvelle tentative
     */
    public function send(Appointment $appointment, string $template, string $subject): void
    {
        try {
            $this->mailer->send((new TemplatedEmail())
                ->to($appointment->getEmail())
                ->subject($subject)
                ->htmlTemplate("email/$template.html.twig")
                ->textTemplate("email/$template.txt.twig")
                ->context([
                    'name' => $appointment->getName(),
                    'slot' => new Slot($appointment->getStartsAt()),
                    'cancel_url' => $this->cancellationLink->for($appointment),
                ]));
        } catch (RateLimitExceededException $e) {
            // Sans cette conversion, chaque dépassement userait une nouvelle tentative, et des messages
            // finiraient dans la file des échecs sans aucune panne. Le limiteur suit l'heure réelle, d'où time().
            $delay = max(0, $e->getRetryAfter()->getTimestamp() - time()) * 1000;

            throw new RecoverableMessageHandlingException('Limite d\'envoi atteinte.', previous: $e, retryDelay: $delay);
        } catch (MailerException|MimeException $e) {
            throw EmailNotSent::because($e);
        }
    }
}
