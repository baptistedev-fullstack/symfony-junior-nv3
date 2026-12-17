<?php

namespace App\Booking;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;

/**
 * Les créneaux proposés : 30 minutes, du lundi au vendredi, de 9 h à 12 h et de 14 h à 17 h à Paris,
 * du lendemain jusqu'à 14 jours plus tard.
 */
final readonly class SlotCalendar
{
    private const DAYS_AHEAD = 14;
    private const SLOT_MINUTES = 30;
    /** Heures de début et de fin (exclue) de chaque plage, à l'heure de Paris. */
    private const RANGES = [['09:00', '12:00'], ['14:00', '17:00']];

    public function __construct(private ClockInterface $clock)
    {
    }

    /**
     * @return list<Slot>
     */
    public function upcoming(): array
    {
        $paris = new \DateTimeZone(Slot::TIME_ZONE);
        $today = $this->clock->now()->setTimezone($paris)->setTime(0, 0);

        $slots = [];
        for ($offset = 1; $offset <= self::DAYS_AHEAD; ++$offset) {
            // La date est avancée jour civil par jour civil, jamais de 24 heures : les jours de changement d'heure font 23 ou 25 heures.
            $day = $today->setDate((int) $today->format('Y'), (int) $today->format('n'), (int) $today->format('j') + $offset);
            if ((int) $day->format('N') >= 6) {
                continue;
            }

            foreach (self::RANGES as [$start, $end]) {
                for ($minutes = $this->minutes($start); $minutes < $this->minutes($end); $minutes += self::SLOT_MINUTES) {
                    // L'heure est composée à Paris, puis convertie : 9 h reste 9 h avant et après le changement.
                    $local = $day->setTime(intdiv($minutes, 60), $minutes % 60);
                    $slots[] = new Slot(DatePoint::createFromInterface($local));
                }
            }
        }

        return $slots;
    }

    /**
     * Ne rend qu'un créneau proposé par upcoming() : un identifiant inventé, passé ou hors horaires n'existe pas.
     */
    public function find(string $key): ?Slot
    {
        foreach ($this->upcoming() as $slot) {
            if ($slot->key() === $key) {
                return $slot;
            }
        }

        return null;
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return (int) $hours * 60 + (int) $minutes;
    }
}
