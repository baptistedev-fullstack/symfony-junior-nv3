<?php

namespace App\Booking;

/**
 * Le créneau a déjà un rendez-vous actif : rien n'a été enregistré.
 */
final class SlotTaken extends \RuntimeException
{
}
