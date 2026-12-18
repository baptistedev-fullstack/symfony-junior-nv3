<?php

namespace App\Tests\DataFixtures;

use App\Booking\Slot;
use App\Booking\SlotCalendar;
use App\DataFixtures\AppFixtures;
use App\Entity\Appointment;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

final class AppFixturesTest extends KernelTestCase
{
    #[DataProvider('startDays')]
    public function testFixturesLoad(string $now): void
    {
        // Horloge figée : les créneaux proposés sont connus, la vérification ne dépend pas de l'heure du test.
        $clock = new MockClock($now);
        $calendar = new SlotCalendar($clock);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        (new AppFixtures($clock, $calendar))->load($entityManager);

        $appointments = $entityManager->getRepository(Appointment::class)->findAll();
        $active = array_filter($appointments, static fn (Appointment $appointment): bool => !$appointment->isCancelled());
        $cancelled = array_filter($appointments, static fn (Appointment $appointment): bool => $appointment->isCancelled());

        $this->assertCount(5, $active);
        $this->assertCount(1, $cancelled);
        foreach ($appointments as $appointment) {
            $this->assertNotNull($calendar->find(new Slot($appointment->getStartsAt())->key()), 'Chaque rendez-vous est sur un créneau proposé.');
            $this->assertStringEndsWith('@example.com', $appointment->getEmail());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function startDays(): iterable
    {
        yield 'lundi' => ['2027-01-04 10:00 UTC'];
        yield 'samedi' => ['2027-01-02 10:00 UTC'];
        yield 'dimanche' => ['2027-01-03 10:00 UTC'];
        yield 'veille de l\'heure d\'été' => ['2027-03-27 10:00 UTC'];
        yield 'veille de l\'heure d\'hiver' => ['2027-10-30 10:00 UTC'];
    }

    public function testFixturesAreTheSameEveryTime(): void
    {
        $clock = new MockClock('2027-01-04 10:00 UTC');
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $fixtures = new AppFixtures($clock, new SlotCalendar($clock));

        $fixtures->load($entityManager);
        $first = $this->snapshot($entityManager);
        $entityManager->createQuery('DELETE FROM '.Appointment::class)->execute();
        $entityManager->clear();
        $fixtures->load($entityManager);

        $this->assertSame($first, $this->snapshot($entityManager));
    }

    /**
     * @return list<string>
     */
    private function snapshot(EntityManagerInterface $entityManager): array
    {
        $lines = array_map(
            static fn (Appointment $appointment): string => implode('|', [$appointment->getName(), $appointment->getEmail(), $appointment->getStartsAt()->format(\DATE_ATOM), (string) $appointment->getCancelledAt()?->format(\DATE_ATOM)]),
            $entityManager->getRepository(Appointment::class)->findAll(),
        );
        sort($lines);

        return $lines;
    }
}
