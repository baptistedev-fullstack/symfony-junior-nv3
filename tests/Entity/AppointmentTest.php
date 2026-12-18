<?php

namespace App\Tests\Entity;

use App\Entity\Appointment;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;

final class AppointmentTest extends TestCase
{
    private function appointment(): Appointment
    {
        return new Appointment('Camille Martin', 'camille@example.com', new DatePoint('2027-01-05 08:00 UTC'), new DatePoint('2027-01-04 10:00 UTC'));
    }

    public function testNewAppointmentIsActive(): void
    {
        $appointment = $this->appointment();

        $this->assertFalse($appointment->isCancelled());
        $this->assertNull($appointment->getCancelledAt());
        $this->assertSame('Camille Martin', $appointment->getName());
        $this->assertSame('camille@example.com', $appointment->getEmail());
    }

    public function testCancelReportsWhetherItChangedAnything(): void
    {
        $appointment = $this->appointment();

        $this->assertTrue($appointment->cancel(new DatePoint('2027-01-04 11:00 UTC')));
        $this->assertTrue($appointment->isCancelled());
        $this->assertFalse($appointment->cancel(new DatePoint('2027-01-04 12:00 UTC')));
    }

    public function testCancelTwiceKeepsTheFirstDate(): void
    {
        $appointment = $this->appointment();

        $appointment->cancel(new DatePoint('2027-01-04 11:00 UTC'));
        $appointment->cancel(new DatePoint('2027-01-04 12:00 UTC'));

        $this->assertSame('2027-01-04T11:00:00+00:00', $appointment->getCancelledAt()->format(\DATE_ATOM));
    }

    public function testDatesAreConvertedToUtc(): void
    {
        $appointment = new Appointment('Camille Martin', 'camille@example.com', new DatePoint('2027-01-05 09:00 Europe/Paris'), new DatePoint('2027-01-04 11:00 Europe/Paris'));
        $appointment->cancel(new DatePoint('2027-01-04 12:00 Europe/Paris'));

        $this->assertSame('2027-01-05T08:00:00+00:00', $appointment->getStartsAt()->format(\DATE_ATOM));
        $this->assertSame('2027-01-04T10:00:00+00:00', $appointment->getCreatedAt()->format(\DATE_ATOM));
        $this->assertSame('2027-01-04T11:00:00+00:00', $appointment->getCancelledAt()->format(\DATE_ATOM));
    }
}
