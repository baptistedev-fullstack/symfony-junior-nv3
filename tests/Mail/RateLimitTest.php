<?php

namespace App\Tests\Mail;

use App\Message\SendConfirmation;
use App\Tests\AppointmentTrait;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

final class RateLimitTest extends WebTestCase
{
    use AppointmentTrait;
    use ClockSensitiveTrait;
    use MessengerAssertionsTrait;

    protected function setUp(): void
    {
        self::mockTime('2027-01-04 10:00 UTC');
        static::createClient();
        $this->clearRateLimits();
    }

    protected function tearDown(): void
    {
        // Sinon, le premier email d'un autre test serait retenu pendant une minute.
        $this->clearRateLimits();
        parent::tearDown();
    }

    public function testLimitDelaysWithoutUsingRetries(): void
    {
        $limiter = static::getContainer()->get('limiter.outgoing_email')->create();
        $this->assertTrue($limiter->consume(30)->isAccepted());
        $this->assertFalse($limiter->consume()->isAccepted());
        $id = (int) $this->createAppointment()->getId();
        static::getContainer()->get(MessageBusInterface::class)->dispatch(new SendConfirmation($id));

        // Huit essais, plus que les six d'une panne. Un nombre maximal : un message retenu revient toujours dans la file.
        $this->assertSame(0, $this->consumeQueuedMessages('async', 8));

        $this->assertQueuedMessageCount(1, 'async');
        $this->assertQueuedMessageCount(0, 'failed');
        // Il attend que la limite, d'une minute, laisse une place.
        $delay = $this->getQueuedMessages('async')[0]->last(DelayStamp::class)?->getDelay();
        $this->assertGreaterThan(0, $delay);
        $this->assertLessThanOrEqual(120_000, $delay);

        $this->clearRateLimits();
        $this->assertSame(1, $this->consumeQueuedMessages('async', 1));
        $this->assertQueuedMessageCount(0, 'async');
    }
}
