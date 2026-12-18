<?php

namespace App\Message;

/**
 * Un email à envoyer en arrière-plan, au sujet d'un rendez-vous.
 *
 * Le message ne contient que l'identifiant : la file et ses journaux ne gardent ni nom, ni adresse, ni lien,
 * et le rendez-vous est relu au moment de l'envoi, dans son état du moment.
 */
abstract readonly class AppointmentMessage
{
    public function __construct(
        public int $appointmentId,
    ) {
    }
}
