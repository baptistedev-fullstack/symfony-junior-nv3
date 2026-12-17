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

    public function testCancellationIsSavedWithItsMessage(): void
    {
        $this->withDoctrineQueue(function (): void {
            $appointment = $this->createAppointment();

            $this->assertTrue(static::getContainer()->get(Booker::class)->cancel($appointment));

            $this->assertTrue($this->findAppointment((int) $appointment->getId())?->isCancelled());
            $this->assertSame(['SendCancellation'], array_column($this->queuedMessages(), 'type'));
        });
    }

    public function testFailureCancelsNothing(): void
    {
        $this->withDoctrineQueue(function (): void {
            $appointment = $this->createAppointment();
            $bus = $this->busThatCalls(static function (): never {
                throw new \RuntimeException('Panne juste après l\'envoi dans la file.');
            });

            try {
                $this->bookerWith($bus)->cancel($appointment);
                $this->fail('La panne devait remonter.');
            } catch (\RuntimeException $e) {
                $this->assertSame('Panne juste après l\'envoi dans la file.', $e->getMessage());
            }

            $this->assertSame(0, $this->countCancelled());
            $this->assertSame([], $this->queuedMessages());
        });
    }

    /**
     * Les deux demandes ont lu le rendez-vous actif. La première l'annule ; la seconde doit s'en apercevoir.
     */
    public function testSecondOfTwoSimultaneousCancellationsAddsNoMessage(): void
    {
        $this->withDoctrineQueue(function (): void {
            $readBefore = $this->createAppointment();
            static::getContainer()->get(Connection::class)->executeStatement('UPDATE appointment SET cancelled_at = starts_at');
            $this->assertFalse($readBefore->isCancelled());

            $this->assertFalse(static::getContainer()->get(Booker::class)->cancel($readBefore));

            $this->assertSame([], $this->queuedMessages());
        });
    }

    /**
     * Relire ne suffit pas : sans verrou, une autre demande peut encore annuler entre la relecture et l'écriture.
     * PostgreSQL note dans xmax la transaction qui a verrouillé la ligne ; 0 veut dire qu'elle est libre.
     */
    public function testAppointmentIsLockedBeforeTheMessageIsQueued(): void
    {
        $this->withDoctrineQueue(function (): void {
            $appointment = $this->createAppointment();
            $connection = static::getContainer()->get(Connection::class);
            $lockedBy = static fn (): int => (int) $connection->fetchOne('SELECT xmax::text::bigint FROM appointment');
            $this->assertSame(0, $lockedBy());

            $during = null;
            $this->bookerWith($this->busThatCalls(static function () use (&$during, $lockedBy): void {
                // L'annulation n'est pas encore écrite : seul un verrou peut remplir xmax.
                $during = $lockedBy();
            }))->cancel($appointment);

            $this->assertGreaterThan(0, $during);
        });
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

    private function bookerWith(MessageBusInterface $bus): Booker
    {
        return new Booker(static::getContainer()->get(EntityManagerInterface::class), $bus, static::getContainer()->get(ClockInterface::class));
    }

    /**
     * Le vrai bus, qui appelle $then juste après avoir mis le message en file.
     */
    private function busThatCalls(\Closure $then): MessageBusInterface
    {
        return new class(static::getContainer()->get(MessageBusInterface::class), $then) implements MessageBusInterface {
            public function __construct(private readonly MessageBusInterface $bus, private readonly \Closure $then)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $envelope = $this->bus->dispatch($message, $stamps);
                ($this->then)();

                return $envelope;
            }
        };
    }

    /**
     * En SQL : après une erreur, l'EntityManager est fermé.
     */
    private function countAppointments(): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM appointment');
    }

    private function countCancelled(): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM appointment WHERE cancelled_at IS NOT NULL');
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
