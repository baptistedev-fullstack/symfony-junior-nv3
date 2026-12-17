<?php

namespace App\Tests\Repository;

use App\Entity\Appointment;
use App\Repository\AppointmentRepository;
use App\Tests\AppointmentTrait;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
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

    public function testAppointmentSurvivesAReloadWithItsCancellation(): void
    {
        $id = $this->createAppointment('2027-01-05 08:00', cancelled: true)->getId();

        $appointment = $this->findAppointment($id);

        $this->assertInstanceOf(Appointment::class, $appointment);
        $this->assertTrue($appointment->isCancelled());
        $this->assertSame('2027-01-04T11:00:00+00:00', $appointment->getCancelledAt()->format(\DATE_ATOM));
    }
}
