<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class KernelTest extends KernelTestCase
{
    use AppointmentTrait;

    private string $previousTimezone;

    protected function setUp(): void
    {
        $this->previousTimezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        date_default_timezone_set($this->previousTimezone);
    }

    public function testDatesAreReadInUtcWhateverThePhpTimezone(): void
    {
        // Un php.ini réglé ailleurs. Le fuseau est imposé ici : le test prouve la même chose sur toutes les machines.
        date_default_timezone_set('America/New_York');
        self::bootKernel();
        $id = $this->createAppointment()->getId();

        // findAppointment() vide le gestionnaire : Doctrine relit la base au lieu de rendre l'objet en mémoire.
        $appointment = $this->findAppointment($id);

        $this->assertSame('2027-01-05T08:00:00+00:00', $appointment->getStartsAt()->format(\DATE_ATOM));
        $this->assertSame('2027-01-04T10:00:00+00:00', $appointment->getCreatedAt()->format(\DATE_ATOM));
    }
}
