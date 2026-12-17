<?php

namespace App\Mail;

use App\Booking\CancellationLink;
use App\Booking\Slot;
use App\Entity\Appointment;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;
use Twig\Error\Error as TwigError;

/**
 * Envoie un email à la personne qui a le rendez-vous. La limite d'envoi est sur la file : voir messenger.yaml.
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
     * @throws EmailNotSent L'envoi a échoué : Messenger fera une nouvelle tentative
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
                    // Jamais le nom saisi : l'adresse n'est pas vérifiée, et n'importe qui ferait envoyer son texte à un inconnu.
                    'slot' => new Slot($appointment->getStartsAt()),
                    'cancel_url' => $this->cancellationLink->for($appointment),
                ]));
        } catch (MailerException|MimeException|TwigError $e) {
            throw EmailNotSent::because($e);
        }
    }
}
