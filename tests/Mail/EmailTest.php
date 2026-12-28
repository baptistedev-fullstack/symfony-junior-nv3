<?php

namespace App\Tests\Mail;

use App\Booking\Booker;
use App\Entity\Appointment;
use App\Message\AppointmentMessage;
use App\Message\SendCancellation;
use App\Message\SendConfirmation;
use App\Message\SendReminder;
use App\Tests\AppointmentTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Email;

/**
 * La file en mémoire respecte le délai du rappel, selon l'horloge du test : après une réservation,
 * consumeQueuedMessages() n'envoie que la confirmation. Le délai réel est vérifié dans BookerTest.
 */
final class EmailTest extends WebTestCase
{
    use AppointmentTrait;
    use ClockSensitiveTrait;
    use MessengerAssertionsTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime('2027-01-04 10:00 UTC');
        $this->client = static::createClient();
        $this->clearRateLimits();
    }

    public function testConfirmation(): void
    {
        $this->book();

        $this->assertSame(1, $this->consumeQueuedMessages('async'));

        $email = $this->sentEmail();
        $this->assertEmailAddressContains($email, 'To', 'lea@example.com');
        $this->assertCount(1, $email->getTo());
        $this->assertEmailHeaderSame($email, 'From', 'Cabinet Exemple <rendez-vous@example.com>');
        $this->assertSame('Votre rendez-vous du mercredi 6 janvier 2027 à 9 h 00', $email->getSubject());
        foreach ([$this->htmlOf($email)->text(), (string) $email->getTextBody()] as $body) {
            $this->assertStringContainsString('Bonjour,', $body);
            $this->assertStringContainsString('mercredi 6 janvier 2027 à 9 h 00', $body);
            $this->assertStringContainsString('heure de Paris', $body);
        }
        $link = $this->linkOf($email);
        $this->assertStringContainsString($link, (string) $email->getTextBody());

        // Le lien de l'email ouvre bien la page d'annulation.
        $this->client->request('GET', $link);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form[method="post"]');
    }

    public function testNoEmailLeavesDuringTests(): void
    {
        $this->send(SendConfirmation::class, $this->createAppointment());

        // Même avec Mailpit démarré : « symfony php » donne alors sa propre variable MAILER_DSN, qui passe avant .env.test.
        $this->assertSame('null://', $this->getMailerEvent()?->getTransport());
    }

    #[DataProvider('seasons')]
    public function testSummerAndWinterTimes(string $utc, string $shown): void
    {
        self::mockTime((new DatePoint($utc.' UTC'))->modify('-2 days'));

        $this->send(SendConfirmation::class, $this->createAppointment($utc));

        $email = $this->sentEmail();
        $this->assertStringEndsWith($shown, (string) $email->getSubject());
        $this->assertStringContainsString($shown, $this->htmlOf($email)->text());
        $this->assertStringContainsString($shown, (string) $email->getTextBody());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function seasons(): iterable
    {
        yield 'hiver' => ['2027-01-05 08:00', 'mardi 5 janvier 2027 à 9 h 00'];
        yield 'été' => ['2027-07-06 07:00', 'mardi 6 juillet 2027 à 9 h 00'];
    }

    /**
     * L'adresse n'est pas vérifiée : avec le nom dans l'email, n'importe qui ferait envoyer son texte à un inconnu.
     */
    public function testNameIsInNoEmail(): void
    {
        $this->book(name: 'Gagnez sur https://pirate.example');
        $id = $this->getQueuedMessages('async')[0]->getMessage()->appointmentId;
        $this->assertSame('Gagnez sur https://pirate.example', $this->findAppointment($id)?->getName());

        foreach ([SendConfirmation::class, SendReminder::class] as $message) {
            static::getContainer()->get(MessageBusInterface::class)->dispatch(new $message($id));
        }
        // La confirmation de la réservation, puis un email de chaque type ; le rappel différé attend.
        $this->assertSame(3, $this->consumeQueuedMessages('async'));
        // L'email d'annulation ne part que pour un rendez-vous vraiment annulé.
        $appointment = $this->findAppointment($id);
        $this->assertNotNull($appointment);
        $this->assertTrue(static::getContainer()->get(Booker::class)->cancel($appointment));
        $this->assertSame(1, $this->consumeQueuedMessages('async'));

        $this->assertEmailCount(4);
        foreach ($this->getMailerMessages() as $email) {
            $this->assertInstanceOf(Email::class, $email);
            $this->assertSame('', $email->getTo()[0]->getName());
            foreach ([$email->getSubject(), $email->getHtmlBody(), $email->getTextBody(), $email->toString()] as $part) {
                $this->assertStringNotContainsString('Gagnez', (string) $part);
                $this->assertStringNotContainsString('pirate', (string) $part);
            }
        }
    }

    #[DataProvider('reminderTimes')]
    public function testReminder(string $now, string $subject): void
    {
        $appointment = $this->createAppointment('2027-01-05 08:00');
        self::mockTime($now);

        $this->send(SendReminder::class, $appointment);

        $email = $this->sentEmail();
        $this->assertSame($subject, $email->getSubject());
        $this->assertEmailAddressContains($email, 'To', 'camille@example.com');
        foreach ([$this->htmlOf($email)->text(), (string) $email->getTextBody()] as $body) {
            $this->assertStringContainsString('mardi 5 janvier 2027 à 9 h 00', $body);
            $this->assertStringContainsString('heure de Paris', $body);
        }
        $this->assertStringContainsString($this->linkOf($email), (string) $email->getTextBody());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function reminderTimes(): iterable
    {
        yield 'la veille' => ['2027-01-04 08:00 UTC', 'Rappel : rendez-vous demain à 9 h 00'];
        // Le jour est celui de Paris : il y est déjà minuit et demi.
        yield 'après minuit à Paris' => ['2027-01-04 23:30 UTC', 'Rappel : rendez-vous aujourd\'hui à 9 h 00'];
        yield 'plus tôt que prévu' => ['2027-01-03 08:00 UTC', 'Rappel : rendez-vous le mardi 5 janvier 2027 à 9 h 00'];
    }

    public function testReminderLeavesTheDayBefore(): void
    {
        $this->book();
        $this->consumeQueuedMessages('async');
        $this->assertQueuedMessageCount(1, 'async', SendReminder::class);

        self::mockTime('2027-01-05 08:00:02 UTC');
        $this->consumeQueuedMessages('async');

        $this->assertQueuedMessageCount(0, 'async');
        $this->assertSame('Rappel : rendez-vous demain à 9 h 00', $this->getMailerMessage(1)?->getSubject());
    }

    public function testCancellation(): void
    {
        $this->send(SendCancellation::class, $this->createAppointment(cancelled: true));

        $email = $this->sentEmail();
        $this->assertSame('Rendez-vous annulé', $email->getSubject());
        $this->assertEmailAddressContains($email, 'To', 'camille@example.com');
        foreach ([$this->htmlOf($email)->text(), (string) $email->getTextBody()] as $body) {
            $this->assertStringContainsString('mardi 5 janvier 2027 à 9 h 00', $body);
            $this->assertStringContainsString('heure de Paris', $body);
            $this->assertStringNotContainsString('/annuler/', $body);
        }
    }

    #[DataProvider('uselessReminders')]
    public function testReminderIsSkipped(string $case): void
    {
        $this->assertSkipped(SendReminder::class, $case);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function uselessReminders(): iterable
    {
        yield 'annulé' => ['annulé'];
        yield 'passé' => ['passé'];
        yield 'supprimé' => ['supprimé'];
    }

    /**
     * @param class-string<AppointmentMessage> $message
     */
    #[DataProvider('uselessEmails')]
    public function testOtherEmailsAreSkipped(string $message, string $case): void
    {
        $this->assertSkipped($message, $case);
    }

    /**
     * @return iterable<string, array{class-string<AppointmentMessage>, string}>
     */
    public static function uselessEmails(): iterable
    {
        yield 'confirmation, annulé' => [SendConfirmation::class, 'annulé'];
        yield 'confirmation, passé' => [SendConfirmation::class, 'passé'];
        yield 'confirmation, supprimé' => [SendConfirmation::class, 'supprimé'];
        // Le message arrive, mais le rendez-vous n'est pas annulé : l'email mentirait.
        yield 'annulation, rendez-vous actif' => [SendCancellation::class, 'actif'];
        yield 'annulation, passé' => [SendCancellation::class, 'passé'];
        yield 'annulation, supprimé' => [SendCancellation::class, 'supprimé'];
    }

    public function testLinkUsesDefaultUriNotTheHostHeader(): void
    {
        $this->book(server: ['HTTP_HOST' => '127.0.0.1:8099']);
        $message = $this->getQueuedMessages('async')[0]->getMessage();

        // Le worker est un autre processus : il n'a jamais vu la requête.
        static::ensureKernelShutdown();
        static::bootKernel();
        static::getContainer()->get(MessageBusInterface::class)->dispatch($message);
        $this->consumeQueuedMessages('async');

        $email = $this->sentEmail();
        $this->assertStringStartsWith('https://rendez-vous.example.com:8443/annuler/', $this->linkOf($email));
        $this->assertStringNotContainsString('127.0.0.1', $email->toString());
    }

    /**
     * @param class-string<AppointmentMessage> $message
     */
    private function assertSkipped(string $message, string $case): void
    {
        $appointment = $this->createAppointment(cancelled: 'annulé' === $case);
        if ('passé' === $case) {
            // L'heure exacte du début : le rendez-vous a commencé.
            self::mockTime('2027-01-05 08:00 UTC');
        }

        $id = (int) $appointment->getId();
        if ('supprimé' === $case) {
            $entityManager = static::getContainer()->get(EntityManagerInterface::class);
            $entityManager->remove($appointment);
            $entityManager->flush();
        }

        // Traité, sans email ni échec : réessayer ne servirait à rien.
        $this->assertSame(1, $this->send($message, $id));
        $this->assertEmailCount(0);
        $this->assertQueuedMessageCount(0, 'async');
        $this->assertQueuedMessageCount(0, 'failed');
    }

    /**
     * @param array<string, string> $server
     */
    private function book(string $name = 'Léa Martin', array $server = []): void
    {
        $this->client->request('POST', '/reserver/20270106T080000Z', [
            'booking' => ['name' => $name, 'email' => 'lea@example.com', '_token' => 'csrf-token'],
        ], server: $server + ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        $this->assertResponseRedirects('/reservation-enregistree', 303);
    }

    /**
     * @param class-string<AppointmentMessage> $message
     */
    private function send(string $message, Appointment|int $appointment): int
    {
        // Le worker relit toujours la base.
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $id = \is_int($appointment) ? $appointment : (int) $appointment->getId();
        static::getContainer()->get(MessageBusInterface::class)->dispatch(new $message($id));

        return $this->consumeQueuedMessages('async');
    }

    private function sentEmail(): Email
    {
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }

    private function htmlOf(Email $email): Crawler
    {
        return new Crawler((string) $email->getHtmlBody());
    }

    private function linkOf(Email $email): string
    {
        return (string) $this->htmlOf($email)->filter('a[href*="/annuler/"]')->attr('href');
    }
}
