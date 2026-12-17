<?php

namespace App\Tests\Repository;

use App\Entity\Appointment;
use App\Repository\AppointmentRepository;
use App\Tests\AppointmentTrait;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;

final class AppointmentRepositoryTest extends KernelTestCase
{
    use AppointmentTrait;

    private function repository(): AppointmentRepository
    {
        return static::getContainer()->get(AppointmentRepository::class);
    }

    public function testTwoActiveAppointmentsCannotShareASlot(): void
    {
        $this->createAppointment('2027-01-05 08:00');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createAppointment('2027-01-05 08:00');
    }

    public function testCancelledSlotCanBeBookedAgain(): void
    {
        $this->createAppointment('2027-01-05 08:00', cancelled: true);

        $second = $this->createAppointment('2027-01-05 08:00');

        $this->assertNotNull($second->getId());
        $this->assertCount(2, $this->repository()->findAll());
    }

    public function testTwoCancelledAppointmentsMayShareASlot(): void
    {
        $this->createAppointment('2027-01-05 08:00', cancelled: true);
        $this->createAppointment('2027-01-05 08:00', cancelled: true);

        $this->assertCount(2, $this->repository()->findAll());
    }

    public function testTakenStartsIgnoresCancelled(): void
    {
        $this->createAppointment('2027-01-05 08:00');
        $this->createAppointment('2027-01-05 08:30', cancelled: true);
        $this->createAppointment('2027-01-05 09:00');

        $taken = $this->repository()->takenStarts(new DatePoint('2027-01-05 00:00 UTC'), new DatePoint('2027-01-06 00:00 UTC'));

        $this->assertSame(['2027-01-05T08:00:00+00:00', '2027-01-05T09:00:00+00:00'], array_map(static fn (DatePoint $date): string => $date->format(\DATE_ATOM), $taken));
    }

    public function testTakenStartsStaysInsideTheRange(): void
    {
        $this->createAppointment('2027-01-04 23:30');
        $this->createAppointment('2027-01-05 08:00');
        $this->createAppointment('2027-01-06 00:00');

        $taken = $this->repository()->takenStarts(new DatePoint('2027-01-05 00:00 UTC'), new DatePoint('2027-01-06 00:00 UTC'));

        // Début inclus, fin exclue.
        $this->assertSame(['2027-01-05T08:00:00+00:00'], array_map(static fn (DatePoint $date): string => $date->format(\DATE_ATOM), $taken));
    }

    #[DataProvider('parisRanges')]
    public function testTakenStartsReadsBoundsInParisAsTheSameInstants(string $startsAtUtc, string $fromParis, string $toParis, string $before): void
    {
        $this->createAppointment($startsAtUtc);
        $this->createAppointment($before);

        $taken = $this->repository()->takenStarts(new DatePoint($fromParis), new DatePoint($toParis));

        // Les bornes à l'heure de Paris désignent des instants : le décalage avec l'UTC ne change pas le résultat.
        $this->assertSame([(new DatePoint($startsAtUtc.' UTC'))->format(\DATE_ATOM)], array_map(static fn (DatePoint $date): string => $date->format(\DATE_ATOM), $taken));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function parisRanges(): iterable
    {
        // 9 h à Paris : 8 h UTC en hiver, 7 h UTC en été. Le rendez-vous « avant » est une heure plus tôt, hors de la plage.
        yield 'hiver' => ['2027-01-05 08:00', '2027-01-05 09:00 Europe/Paris', '2027-01-05 09:30 Europe/Paris', '2027-01-05 07:00'];
        yield 'été' => ['2027-07-06 07:00', '2027-07-06 09:00 Europe/Paris', '2027-07-06 09:30 Europe/Paris', '2027-07-06 06:00'];
    }

    public function testAppointmentSurvivesAReloadWithItsCancellation(): void
    {
        $id = $this->createAppointment('2027-01-05 08:00', cancelled: true)->getId();

        $appointment = $this->findAppointment($id);

        $this->assertInstanceOf(Appointment::class, $appointment);
        $this->assertTrue($appointment->isCancelled());
        $this->assertSame('2027-01-04T11:00:00+00:00', $appointment->getCancelledAt()->format(\DATE_ATOM));
    }
}
