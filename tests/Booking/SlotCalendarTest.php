<?php

namespace App\Tests\Booking;

use App\Booking\Slot;
use App\Booking\SlotCalendar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Clock\MockClock;

final class SlotCalendarTest extends TestCase
{
    /**
     * Le lundi 4 janvier 2027 est un jour ouvré, en heure d'hiver.
     */
    private function calendarAt(string $now = '2027-01-04 10:00 UTC'): SlotCalendar
    {
        return new SlotCalendar(new MockClock($now));
    }

    /**
     * @return list<string> Heures locales « Y-m-d H:i » des créneaux, dans l'ordre
     */
    private function localTimes(SlotCalendar $calendar): array
    {
        return array_map(static fn (Slot $slot): string => $slot->local()->format('Y-m-d H:i'), $calendar->upcoming());
    }

    public function testDayHasTwelveSlots(): void
    {
        $times = $this->localTimes($this->calendarAt());

        $tuesday = array_values(array_filter($times, static fn (string $time): bool => str_starts_with($time, '2027-01-05')));

        $this->assertSame([
            '2027-01-05 09:00', '2027-01-05 09:30', '2027-01-05 10:00', '2027-01-05 10:30', '2027-01-05 11:00', '2027-01-05 11:30',
            '2027-01-05 14:00', '2027-01-05 14:30', '2027-01-05 15:00', '2027-01-05 15:30', '2027-01-05 16:00', '2027-01-05 16:30',
        ], $tuesday);
    }

    public function testWeekendIsClosed(): void
    {
        $days = array_unique(array_map(static fn (string $time): string => substr($time, 0, 10), $this->localTimes($this->calendarAt())));

        $this->assertNotContains('2027-01-09', $days); // samedi
        $this->assertNotContains('2027-01-10', $days); // dimanche
        $this->assertContains('2027-01-08', $days); // vendredi
        $this->assertContains('2027-01-11', $days); // lundi
    }

    public function testCalendarRunsFromTomorrowForFourteenDays(): void
    {
        $times = $this->localTimes($this->calendarAt());
        $days = array_values(array_unique(array_map(static fn (string $time): string => substr($time, 0, 10), $times)));

        // Du mardi 5 au lundi 18 janvier : dix jours ouvrés, ni aujourd'hui ni le 15e jour.
        $this->assertSame(['2027-01-05', '2027-01-06', '2027-01-07', '2027-01-08', '2027-01-11', '2027-01-12', '2027-01-13', '2027-01-14', '2027-01-15', '2027-01-18'], $days);
        $this->assertCount(120, $times);
    }

    public function testLateEveningInParisIsAlreadyTomorrow(): void
    {
        // 23 h 30 UTC le 4 janvier : il est 0 h 30 le 5 à Paris, donc « demain » est le 6.
        $times = $this->localTimes($this->calendarAt('2027-01-04 23:30 UTC'));

        $this->assertSame('2027-01-06 09:00', $times[0]);
        $this->assertNotContains('2027-01-05 09:00', $times);
    }

    #[DataProvider('timeChangeDays')]
    public function testNineOClockStaysNineOClock(string $now, string $day, string $utc): void
    {
        $calendar = $this->calendarAt($now);

        $nineOClock = array_values(array_filter(
            $calendar->upcoming(),
            static fn (Slot $slot): bool => $slot->local()->format('Y-m-d H:i') === $day.' 09:00',
        ));

        $this->assertCount(1, $nineOClock);
        $this->assertSame($utc, $nineOClock[0]->key());
    }

    /**
     * Passage à l'heure d'été le dimanche 28 mars 2027, à l'heure d'hiver le dimanche 31 octobre 2027 (journée de 25 heures).
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function timeChangeDays(): iterable
    {
        yield 'avant l\'heure d\'été' => ['2027-03-25 10:00 UTC', '2027-03-26', '20270326T080000Z'];
        yield 'après l\'heure d\'été' => ['2027-03-25 10:00 UTC', '2027-03-29', '20270329T070000Z'];
        yield 'avant l\'heure d\'hiver' => ['2027-10-28 10:00 UTC', '2027-10-29', '20271029T070000Z'];
        yield 'après l\'heure d\'hiver' => ['2027-10-28 10:00 UTC', '2027-11-01', '20271101T080000Z'];
    }

    public function testMidnightInParisInSummerIsAlreadyTomorrow(): void
    {
        // 22 h 30 UTC le 5 juillet : il est 0 h 30 le 6 à Paris (UTC+2), donc « demain » est le 7.
        $times = $this->localTimes($this->calendarAt('2027-07-05 22:30 UTC'));

        $this->assertSame('2027-07-07 09:00', $times[0]);
        $this->assertNotContains('2027-07-06 09:00', $times);
    }

    public function testDayOfTheWinterTimeChangeStillHasTwelveSlots(): void
    {
        // Le lundi 1er novembre suit la journée de 25 heures : douze créneaux, 9 h à 16 h 30 locales.
        $day = array_filter($this->localTimes($this->calendarAt('2027-10-31 10:00 UTC')), static fn (string $time): bool => str_starts_with($time, '2027-11-01'));

        $this->assertCount(12, $day);
    }

    public function testFindReturnsAnOfferedSlot(): void
    {
        $slot = $this->calendarAt()->find('20270105T133000Z');

        $this->assertNotNull($slot);
        $this->assertSame('20270105T133000Z', $slot->key());
        $this->assertSame('2027-01-05 14:30', $slot->local()->format('Y-m-d H:i'));
    }

    #[DataProvider('refusedKeys')]
    public function testFindRefusesASlotNotOffered(string $key): void
    {
        $this->assertNull($this->calendarAt()->find($key));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedKeys(): iterable
    {
        yield 'vide' => [''];
        yield 'texte' => ['x'];
        yield 'aujourd\'hui, déjà passé' => ['20270104T130000Z'];
        yield 'dimanche' => ['20270110T080000Z'];
        yield 'samedi' => ['20270109T080000Z'];
        yield '9 h 10' => ['20270105T081000Z'];
        yield 'pause de midi' => ['20270105T120000Z'];
        yield 'après 17 h' => ['20270105T160000Z'];
        yield '15 jours' => ['20270119T080000Z'];
        yield 'en heure locale' => ['2027-01-05 09:00'];
    }

    public function testSlotKeyIsUtcAndLocalIsParis(): void
    {
        $slot = new Slot(new DatePoint('2027-07-06 07:00 UTC'));

        $this->assertSame('20270706T070000Z', $slot->key());
        $this->assertSame('2027-07-06 09:00 Europe/Paris', $slot->local()->format('Y-m-d H:i e'));
    }
}
