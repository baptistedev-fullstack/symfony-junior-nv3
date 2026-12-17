<?php

namespace App\Booking;

use Symfony\Component\Clock\DatePoint;

/**
 * Un créneau de rendez-vous : un début, en UTC, et sa lecture à l'heure de Paris.
 */
final readonly class Slot
{
    public const TIME_ZONE = 'Europe/Paris';

    public DatePoint $startsAt;

    public function __construct(DatePoint $startsAt)
    {
        $this->startsAt = $startsAt->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * Identifiant du créneau dans les adresses et les formulaires, en UTC : « 20270104T080000Z ».
     */
    public function key(): string
    {
        return $this->startsAt->format('Ymd\THis\Z');
    }

    /**
     * Le début à l'heure de Paris, celle que voit le visiteur.
     */
    public function local(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->startsAt)->setTimezone(new \DateTimeZone(self::TIME_ZONE));
    }

    /**
     * « lundi 4 janvier 2027 », à l'heure de Paris.
     */
    public function date(): string
    {
        $formatter = new \IntlDateFormatter('fr', timezone: self::TIME_ZONE, pattern: 'EEEE d MMMM y');

        return (string) $formatter->format($this->startsAt);
    }

    /**
     * « 9 h 00 », à l'heure de Paris.
     */
    public function time(): string
    {
        return $this->local()->format('G \h i');
    }
}
