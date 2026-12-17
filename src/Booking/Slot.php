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
}
