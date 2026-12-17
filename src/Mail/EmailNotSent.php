<?php

namespace App\Mail;

/**
 * L'envoi a échoué. Messenger écrit ce message dans ses journaux, et le garde en base avec le message en échec :
 * il ne doit contenir ni adresse, ni lien.
 */
final class EmailNotSent extends \RuntimeException
{
    /**
     * Beaucoup de serveurs répètent l'adresse du destinataire dans leur refus.
     *
     * L'erreur d'origine n'est pas jointe (previous) : elle serait enregistrée avec son texte complet.
     */
    public static function because(\Throwable $error): self
    {
        $reason = preg_replace([
            '~https?://\S+~i',
            // Un lien cité sans son début ; « %3D » est un « = » encodé.
            '~_hash(?:=|%3D)\S+~i',
            // lea@example.com, lea%40example.com et "lea martin"@example.com
            '~(?:"[^"]*"|[^\s<>"]*)(?:@|%40)[^\s<>"]*~i',
        ], ['[lien masqué]', '[signature masquée]', '[adresse masquée]'], $error->getMessage());

        return new self(\sprintf('%s : %s', (new \ReflectionClass($error))->getShortName(), $reason), (int) $error->getCode());
    }
}
