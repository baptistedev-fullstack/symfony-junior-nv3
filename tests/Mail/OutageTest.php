<?php

namespace App\Tests\Mail;

use App\Message\SendConfirmation;
use App\Tests\AppointmentTrait;
use App\Tests\FakeMailTransport;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

/**
 * Le créneau est celui du lendemain matin : la réservation ne met que la confirmation en file, car l'heure du rappel est passée.
 *
 * consumeQueuedMessages() joue les nouvelles tentatives sans attendre leur délai, puis relance l'exception de l'échec définitif.
 */
final class OutageTest extends WebTestCase
{
    use AppointmentTrait;
    use ClockSensitiveTrait;
    use MessengerAssertionsTrait;

    private KernelBrowser $client;
    private FakeMailTransport $mailServer;

    protected function setUp(): void
    {
        self::mockTime('2027-01-04 10:00 UTC');
        $this->client = static::createClient();
        // Les échecs voulus n'ont pas à s'afficher pendant les tests.
        static::getContainer()->set('logger', new NullLogger());
        $this->clearRateLimits();
        $this->mailServer = new FakeMailTransport();
        static::getContainer()->set('mailer.transports', $this->mailServer);
    }

    public function testBookingWorksWhileTheMailServerIsDown(): void
    {
        $this->book();

        $this->assertQueuedMessageCount(1, 'async');
        $this->assertQueuedMessageCount(1, 'async', SendConfirmation::class);
        // La page n'a même pas essayé d'envoyer l'email.
        $this->assertSame(0, $this->mailServer->attempts);
    }

    public function testMessageIsRetriedThenKept(): void
    {
        $this->book();

        $this->consumeUntilFinalFailure();

        $this->assertSame(6, $this->mailServer->attempts);
        $this->assertQueuedMessageCount(0, 'async');
        $this->assertQueuedMessageCount(1, 'failed');
    }

    /**
     * Le message gardé contient l'erreur du serveur, et « messenger:failed:show » l'affiche.
     */
    public function testKeptMessageNamesNobody(): void
    {
        $this->book();

        $this->consumeUntilFinalFailure();

        $envelope = $this->getQueuedMessages('failed')[0];
        $this->assertStringContainsString('451 4.3.0', (string) $envelope->last(ErrorDetailsStamp::class)?->getExceptionMessage());
        // Tel que le transport Doctrine l'écrit en base.
        $saved = (new PhpSerializer())->encode($envelope)['body'];
        $this->assertStringContainsString('451 4.3.0', $saved);
        $this->assertStringNotContainsString('lea@example.com', $saved);
        $this->assertStringNotContainsString('_hash=', $saved);
    }

    public function testKeptMessageIsSentWhenTheServerIsBack(): void
    {
        $this->book();
        $this->consumeUntilFinalFailure();

        $this->mailServer->failures = 0;
        $this->consumeQueuedMessages('failed');

        $this->assertSame(1, $this->mailServer->sent);
        $this->assertQueuedMessageCount(0, 'async');
        $this->assertQueuedMessageCount(0, 'failed');
    }

    /**
     * Par défaut, Symfony supprime un message de « failed » après trois nouvelles tentatives :
     * rejouer la file des échecs pendant la panne perdrait les emails.
     */
    public function testKeptMessageIsNotLostWhenItIsRetriedTooEarly(): void
    {
        $this->book();
        $this->consumeUntilFinalFailure();

        // Un nombre maximal : tant que le serveur est en panne, le message revient toujours dans la file.
        $this->consumeQueuedMessages('failed', 20);
        $this->assertSame(26, $this->mailServer->attempts);
        $this->assertQueuedMessageCount(1, 'failed');

        $this->mailServer->failures = 0;
        $this->consumeQueuedMessages('failed');
        $this->assertSame(1, $this->mailServer->sent);
        $this->assertQueuedMessageCount(0, 'failed');
    }

    public function testShortOutageNeedsNoHelp(): void
    {
        $this->mailServer->failures = 2;
        $this->book();

        $this->consumeQueuedMessages('async');

        $this->assertSame(3, $this->mailServer->attempts);
        $this->assertSame(1, $this->mailServer->sent);
        $this->assertQueuedMessageCount(0, 'async');
        $this->assertQueuedMessageCount(0, 'failed');
    }

    /**
     * Changer APP_SECRET est une opération normale : les messages déjà gardés doivent rester utilisables.
     * Sur la vraie file : celle en mémoire ne lit ni n'écrit de signature.
     */
    #[DataProvider('serverStates')]
    public function testKeptMessageSurvivesAChangeOfSecret(int $failures, int $sent, int $kept): void
    {
        $previous = [$_SERVER, $_ENV];
        $_SERVER['MESSENGER_FAILED_DSN'] = $_ENV['MESSENGER_FAILED_DSN'] = 'doctrine://default?queue_name=failed&auto_setup=0';

        try {
            static::ensureKernelShutdown();
            self::bootKernel();
            $id = (int) $this->createAppointment()->getId();
            static::getContainer()->get('messenger.transport.failed')->send(new Envelope(new SendConfirmation($id), [new SentToFailureTransportStamp('async')]));

            $_SERVER['APP_SECRET'] = $_ENV['APP_SECRET'] = 'un-autre-secret';
            static::ensureKernelShutdown();
            $kernel = self::bootKernel();
            static::getContainer()->set('logger', new NullLogger());
            static::getContainer()->set('mailer.transports', $mailServer = new FakeMailTransport($failures));
            $messageId = static::getContainer()->get(Connection::class)->fetchOne("SELECT id FROM messenger_messages WHERE queue_name = 'failed'");

            (new CommandTester((new Application($kernel))->find('messenger:failed:retry')))->execute(['id' => [$messageId], '--force' => true]);

            $this->assertSame($sent, $mailServer->sent);
            $this->assertSame($kept, (int) static::getContainer()->get(Connection::class)->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'failed'"));
        } finally {
            [$_SERVER, $_ENV] = $previous;
        }
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function serverStates(): iterable
    {
        yield 'serveur revenu : envoyé' => [0, 1, 0];
        yield 'serveur encore en panne : gardé' => [\PHP_INT_MAX, 0, 1];
    }

    private function book(): void
    {
        $this->client->request('POST', '/reserver/20270105T080000Z', [
            'booking' => ['name' => 'Léa Martin', 'email' => 'lea@example.com', '_token' => 'csrf-token'],
        ], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        $this->assertResponseRedirects('/reservation-enregistree', 303);
    }

    private function consumeUntilFinalFailure(): void
    {
        try {
            $this->consumeQueuedMessages('async');
        } catch (HandlerFailedException) {
            return;
        }

        $this->fail('Le serveur d\'email est en panne : l\'envoi devait échouer.');
    }
}
