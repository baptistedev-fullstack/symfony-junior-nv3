<?php

namespace App\Tests\Mail;

use App\Message\SendConfirmation;
use App\Tests\AppointmentTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * La limite d'envoi est sur la file, pas sur le transport d'email : le worker attend, et aucun message n'échoue.
 *
 * L'attente elle-même n'est pas jouée ici : consumeQueuedMessages() lance un worker sans limite.
 */
final class RateLimitTest extends KernelTestCase
{
    use AppointmentTrait;
    use ClockSensitiveTrait;
    use MessengerAssertionsTrait;

    protected function setUp(): void
    {
        self::mockTime('2027-01-04 10:00 UTC');
        self::bootKernel();
        $this->clearRateLimits();
    }

    protected function tearDown(): void
    {
        $this->clearRateLimits();
        parent::tearDown();
    }

    public function testQueueGivesOneTokenEveryTwoSeconds(): void
    {
        $limiters = static::getContainer()->get('messenger.rate_limiter_locator');
        $this->assertTrue($limiters->has('async'));
        $limiter = $limiters->get('async')->create();

        $this->assertTrue($limiter->consume(5)->isAccepted());
        $refused = $limiter->consume();

        // Une attente courte : le worker reste arrêtable, et le message n'est pas tenu longtemps.
        $this->assertFalse($refused->isAccepted());
        $this->assertEqualsWithDelta(2, $refused->getRetryAfter()->getTimestamp() - time(), 1);
    }

    public function testMailTransportHasNoLimit(): void
    {
        $id = (int) $this->createAppointment()->getId();
        for ($i = 0; $i < 60; ++$i) {
            static::getContainer()->get(MessageBusInterface::class)->dispatch(new SendConfirmation($id));
        }

        // Avec une limite sur le transport d'email, les derniers messages seraient refusés.
        $this->assertSame(60, $this->consumeQueuedMessages('async', 60));
        $this->assertQueuedMessageCount(0, 'async');
        $this->assertQueuedMessageCount(0, 'failed');
    }
}
