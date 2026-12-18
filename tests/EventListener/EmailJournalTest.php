<?php

namespace App\Tests\EventListener;

use App\Message\SendConfirmation;
use App\Tests\AppointmentTrait;
use App\Tests\FakeMailTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

final class EmailJournalTest extends KernelTestCase
{
    use AppointmentTrait;
    use ClockSensitiveTrait;
    use MessengerAssertionsTrait;

    #[DataProvider('outcomes')]
    public function testJournalNamesTheAppointmentNotThePerson(int $failures, string $expected, int $count): void
    {
        self::mockTime('2027-01-04 10:00 UTC');
        self::bootKernel();
        $logger = new class extends AbstractLogger {
            /** @var list<string> Message complet, données jointes et erreurs en chaîne comprises */
            public array $lines = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $replacements = [];
                foreach ($context as $key => $value) {
                    $replacements['{'.$key.'}'] = \is_scalar($value) || $value instanceof \Stringable ? (string) $value : get_debug_type($value);
                }
                $this->lines[] = $level.' '.strtr($message, $replacements).' '.implode(' ', $replacements);
            }
        };
        static::getContainer()->set('logger', $logger);
        static::getContainer()->set('mailer.transports', new FakeMailTransport($failures));
        $id = (int) $this->createAppointment()->getId();
        static::getContainer()->get(MessageBusInterface::class)->dispatch(new SendConfirmation($id));

        try {
            $this->consumeQueuedMessages('async');
        } catch (HandlerFailedException) {
        }

        $journal = preg_grep('/^\w+ SendConfirmation, rendez-vous '.$id.' : '.$expected.' \d+ ms\./', $logger->lines);
        $this->assertCount($count, $journal ?: [], implode("\n", $logger->lines));
        // Tous les journaux, ceux de Symfony compris.
        $all = implode("\n", $logger->lines);
        $this->assertStringContainsString('Sending message', $all);
        $this->assertStringNotContainsString('camille@', $all);
        $this->assertStringNotContainsString('Camille', $all);
        $this->assertStringNotContainsString('_hash=', $all);
    }

    /**
     * @return iterable<string, array{int, string, int}>
     */
    public static function outcomes(): iterable
    {
        yield 'succès' => [0, 'traité en', 1];
        yield 'échec, à chacun des six essais' => [\PHP_INT_MAX, 'échec après', 6];
    }
}
