<?php

namespace App\Tests;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Un serveur d'email en panne pendant les $failures premiers envois, puis réparé.
 *
 * À mettre à la place du service « mailer.transports » avant la première requête du test.
 */
final class FakeMailTransport implements TransportInterface
{
    public int $attempts = 0;
    public int $sent = 0;

    public function __construct(public int $failures = \PHP_INT_MAX)
    {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        ++$this->attempts;
        if ($this->attempts <= $this->failures) {
            // Comme beaucoup de vrais serveurs, celui-ci répète l'adresse du destinataire et un lien du message dans son refus.
            $to = $message instanceof Email ? $message->getTo()[0]->getAddress() : '';

            throw new UnexpectedResponseException(\sprintf('Expected response code "250" but got code "451", with message "451 4.3.0 <%s>: try again, see https://rendez-vous.example.com/annuler/1?_hash=secret".', $to), 451);
        }
        ++$this->sent;

        return null;
    }

    /**
     * Le Kernel l'appelle en s'arrêtant, pour fermer la connexion au serveur.
     */
    public function close(): void
    {
    }

    public function __toString(): string
    {
        return 'fake://';
    }
}
