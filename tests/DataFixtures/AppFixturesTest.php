<?php

namespace App\Tests\DataFixtures;

use App\Booking\Slot;
use App\Booking\SlotCalendar;
use App\DataFixtures\AppFixtures;
use App\Entity\Appointment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

final class AppFixturesTest extends KernelTestCase
{
    public function testFixturesLoad(): void
    {
        // Horloge figée : les créneaux proposés sont connus, la vérification ne dépend pas de l'heure du test.
        $clock = new MockClock('2027-01-04 10:00 UTC');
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
