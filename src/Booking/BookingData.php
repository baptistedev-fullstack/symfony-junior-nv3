<?php

namespace App\Booking;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * La saisie du formulaire de réservation. Le rendez-vous n'est créé qu'une fois la saisie valide.
 */
class BookingData
{
    // Sequentially : le champ n'affiche qu'un message, le premier qui échoue.
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Écrivez votre nom.'),
        new Assert\Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser 100 caractères.'),
    ])]
    public ?string $name = null;

    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Écrivez votre adresse email.'),
        new Assert\Length(max: 180, maxMessage: self::INVALID_EMAIL),
        // La règle du navigateur, avec en plus un domaine complet : « lea@localhost » est refusée.
        new Assert\Email(message: self::INVALID_EMAIL, mode: Assert\Email::VALIDATION_MODE_HTML5),
        // La règle de Mailer : sans elle, « lea..martin@example.com » passerait ici et échouerait à l'envoi.
        new Assert\Email(message: self::INVALID_EMAIL, mode: Assert\Email::VALIDATION_MODE_STRICT),
    ])]
    public ?string $email = null;

    public const INVALID_EMAIL = 'Cette adresse email n\'est pas valide.';
}
