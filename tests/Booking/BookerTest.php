<?php

namespace App\Tests\Booking;

use App\Booking\Booker;
use App\Booking\BookingData;
use App\Booking\Slot;
use App\Booking\SlotTaken;
use App\Entity\Appointment;
use App\Tests\AppointmentTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Ces tests utilisent la vraie file Doctrine : une file en mémoire ignore les transactions de la base.
 */
final class BookerTest extends KernelTestCase
{
    use AppointmentTrait;
    use ClockSensitiveTrait;

    public function testAppointmentAndMessagesAreSavedTogether(): void
    {
        $this->withDoctrineQueue(function (): void {
            $appointment = $this->book('2027-01-06 08:00');

            $saved = $this->findAppointment((int) $appointment->getId());
            $this->assertSame('Léa Martin', $saved?->getName());
            $this->assertSame('lea@example.com', $saved->getEmail());
            $this->assertSame('2027-01-06T08:00:00+00:00', $saved->getStartsAt()->format(\DATE_ATOM));
            $this->assertSame('2027-01-04T10:00:00+00:00', $saved->getCreatedAt()->format(\DATE_ATOM));
            $this->assertSame(1, $this->countAppointments());

            $messages = $this->queuedMessages();
            $this->assertSame(['SendConfirmation', 'SendReminder'], array_column($messages, 'type'));
            foreach ($messages as $message) {
                // Le message contient l'identifiant, jamais le nom ni l'adresse.
                $this->assertStringContainsString('appointmentId\";i:'.$appointment->getId().';', $message['body']);
                $this->assertStringNotContainsString('Martin', $message['body']);
                $this->assertStringNotContainsString('example.com', $message['body']);
            }
        });
    }

    public function testFailureSavesNothing(): void
    {
        $this->withDoctrineQueue(function (): void {
            $bus = new class(static::getContainer()->get(MessageBusInterface::class)) implements MessageBusInterface {
                public int $dispatched = 0;

                public function __construct(private readonly MessageBusInterface $bus)
                {
                }

                public function dispatch(object $message, array $stamps = []): Envelope
                {
                    $this->bus->dispatch($message, $stamps);
                    ++$this->dispatched;

                    throw new \RuntimeException('Panne juste après l\'envoi dans la file.');
                }
            };
            $booker = new Booker(static::getContainer()->get(EntityManagerInterface::class), $bus, static::getContainer()->get(ClockInterface::class));

            try {
                $this->book('2027-01-06 08:00', $booker);
                $this->fail('La panne devait remonter.');
            } catch (\RuntimeException $e) {
                $this->assertSame('Panne juste après l\'envoi dans la file.', $e->getMessage());
            }

            $this->assertSame(1, $bus->dispatched);
            $this->assertSame(0, $this->countAppointments());
            $this->assertSame([], $this->queuedMessages());
        });
    }

    public function testTakenSlotAddsNoMessage(): void
    {
        $this->withDoctrineQueue(function (): void {
            $this->createAppointment('2027-01-06 08:00');

            try {
                $this->book('2027-01-06 08:00');
                $this->fail('Le créneau est déjà pris.');
            } catch (SlotTaken) {
            }

            $this->assertSame(1, $this->countAppointments());
            $this->assertSame([], $this->queuedMessages());
        });
    }

    public function testReminderWaitsUntilTheDayBefore(): void
    {
        $this->withDoctrineQueue(function (): void {
            $this->book('2027-01-06 08:00');

            [$confirmation, $reminder] = $this->queuedMessages();
            $this->assertSame(0, $confirmation['delay']);
            // Du 4 janvier 10 h au 5 janvier 8 h UTC : 22 heures. Le transport arrondit à la seconde suivante.
            $this->assertEqualsWithDelta(22 * 3600, $reminder['delay'], 1);
        });
    }

    #[DataProvider('lateBookings')]
    public function testNoReminderWhenTheDayBeforeIsPast(string $now): void
    {
        $this->withDoctrineQueue(function (): void {
            $this->book('2027-01-05 08:00');

            $this->assertSame(['SendConfirmation'], array_column($this->queuedMessages(), 'type'));
        }, $now);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function lateBookings(): iterable
    {
        yield 'à midi, pour le lendemain 9 h' => ['2027-01-04 12:00 Europe/Paris'];
        yield 'exactement 24 heures avant' => ['2027-01-04 09:00 Europe/Paris'];
    }

    /**
     * La variable est changée avant le démarrage du Kernel, et toujours remise : les autres tests gardent la file en mémoire.
     */
    private function withDoctrineQueue(\Closure $test, string $now = '2027-01-04 10:00 UTC'): void
    {
        $server = $_SERVER['MESSENGER_TRANSPORT_DSN'];
        $env = $_ENV['MESSENGER_TRANSPORT_DSN'];
        $_SERVER['MESSENGER_TRANSPORT_DSN'] = $_ENV['MESSENGER_TRANSPORT_DSN'] = 'doctrine://default?auto_setup=0';

        try {
            self::mockTime(new DatePoint($now));
            self::bootKernel();
            $test();
        } finally {
            $_SERVER['MESSENGER_TRANSPORT_DSN'] = $server;
            $_ENV['MESSENGER_TRANSPORT_DSN'] = $env;
        }
    }

    private function book(string $startsAtUtc, ?Booker $booker = null): Appointment
    {
        $data = new BookingData();
        $data->name = 'Léa Martin';
        $data->email = 'lea@example.com';

        return ($booker ?? static::getContainer()->get(Booker::class))->book(new Slot(new DatePoint($startsAtUtc.' UTC')), $data);
    }

    /**
     * En SQL : après une erreur, l'EntityManager est fermé.
     */
    private function countAppointments(): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM appointment');
    }

    /**
     * Le délai est lu entre created_at et available_at : le transport Doctrine part de l'heure réelle, pas de l'horloge du test.
     *
     * @return list<array{type: string, delay: int, body: string}>
     */
    private function queuedMessages(): array
    {
        $rows = static::getContainer()->get(Connection::class)->fetchAllAssociative(
            'SELECT body, EXTRACT(EPOCH FROM available_at - created_at)::int AS delay FROM messenger_messages ORDER BY id',
        );

        return array_map(static function (array $row): array {
            preg_match('/App\\\\+Message\\\\+(\w+)/', $row['body'], $match);

            return ['type' => $match[1] ?? '', 'delay' => (int) $row['delay'], 'body' => $row['body']];
        }, $rows);
    }
}
