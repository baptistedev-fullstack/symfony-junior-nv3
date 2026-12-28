<?php

namespace App\Tests\Controller;

use App\Entity\Appointment;
use App\Message\SendCancellation;
use App\Message\SendConfirmation;
use App\Tests\AppointmentTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Email;

/**
 * La signature couvre le protocole, l'hôte et le port : chaque test demande l'adresse complète, telle qu'elle est dans l'email.
 */
final class CancellationTest extends WebTestCase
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

    public function testOpeningTheLinkChangesNothing(): void
    {
        $appointment = $this->createAppointment();
        $link = $this->linkFor($appointment);

        // Les messageries et les antivirus ouvrent les liens tout seuls.
        foreach (['GET', 'HEAD'] as $method) {
            $this->client->request($method, $link);
            $this->assertResponseIsSuccessful();
            $this->assertNothingIsCancelled($appointment);
        }

        $this->client->request('GET', $link);
        $this->assertSelectorTextSame('h1', 'Annuler ce rendez-vous ?');
        $this->assertSelectorTextContains('main', 'mardi 5 janvier 2027 à 9 h 00');
        $this->assertSelectorTextContains('main', 'heure de Paris');
        $this->assertSelectorTextSame('button', 'Annuler le rendez-vous');
        // La page ne dit pas à qui est le rendez-vous : un lien se transfère facilement.
        $this->assertStringNotContainsString('Camille', (string) $this->client->getResponse()->getContent());
    }

    public function testCancelFreesTheSlotAndSendsAnEmail(): void
    {
        $appointment = $this->createAppointment();
        $this->client->request('GET', $this->linkFor($appointment));

        $this->client->submitForm('Annuler le rendez-vous');

        $this->assertResponseRedirects('/rendez-vous-annule', 303);
        $this->assertSame('2027-01-04T10:00:00+00:00', $this->findAppointment((int) $appointment->getId())?->getCancelledAt()?->format(\DATE_ATOM));
        $this->assertQueuedMessageCount(1, 'async');
        $this->assertEquals(new SendCancellation((int) $appointment->getId()), $this->getQueuedMessages('async')[0]->getMessage());
        $this->consumeQueuedMessages('async');
        // Le premier email est la confirmation, d'où vient le lien.
        $this->assertEmailCount(2);
        $email = $this->getMailerMessage(1);
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame('Rendez-vous annulé', $email->getSubject());

        $this->client->followRedirect();
        $this->assertSelectorTextSame('h1', 'Rendez-vous annulé.');
        $this->client->request('GET', '/');
        $this->assertSelectorExists('a[href="/reserver/20270105T080000Z"]');
    }

    public function testSignedAddressIsNeverSentAsReferer(): void
    {
        $appointment = $this->createAppointment();
        $link = $this->linkFor($appointment);

        // La page affichée, l'annulation, puis la page d'un rendez-vous déjà annulé.
        foreach (['GET', 'POST', 'POST'] as $method) {
            $this->client->request($method, $link);
            $this->assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        }
    }

    public function testCancelTwice(): void
    {
        $appointment = $this->createAppointment();
        $link = $this->linkFor($appointment);
        $form = $this->client->request('GET', $link)->selectButton('Annuler le rendez-vous')->form();

        $this->client->submit($form);
        $this->assertResponseRedirects('/rendez-vous-annule', 303);
        self::mockTime('2027-01-04 11:00 UTC');
        foreach (['POST', 'GET'] as $method) {
            $this->client->request($method, $link);

            $this->assertResponseStatusCodeSame(200);
            $this->assertSelectorTextSame('h1', 'Ce rendez-vous est déjà annulé.');
            $this->assertSelectorNotExists('form');
        }

        $this->assertQueuedMessageCount(1, 'async', SendCancellation::class);
        // La première date est gardée.
        $this->assertSame('2027-01-04T10:00:00+00:00', $this->findAppointment((int) $appointment->getId())?->getCancelledAt()?->format(\DATE_ATOM));
    }

    #[DataProvider('changes')]
    public function testChangedLinkIsNotFound(string $change): void
    {
        $appointment = $this->createAppointment();
        $other = $this->createAppointment('2027-01-05 08:30');
        $link = $this->linkFor($appointment);
        $changed = match ($change) {
            'autre id' => str_replace('/annuler/'.$appointment->getId().'?', '/annuler/'.$other->getId().'?', $link),
            'id démesuré' => str_replace('/annuler/'.$appointment->getId().'?', '/annuler/99999999999999999999?', $link),
            'sans signature' => preg_replace('/&?_hash=[^&]+/', '', $link),
            'sans paramètre' => strtok($link, '?'),
            // Un autre caractère que celui de départ : une signature sur 64 commence déjà par « _ ».
            'signature fausse' => preg_replace_callback('/_hash=(.)/', static fn (array $m): string => '_hash='.('_' === $m[1] ? '-' : '_'), $link),
            'expiration modifiée' => preg_replace_callback('/_expiration=(\d+)/', static fn (array $m): string => '_expiration='.((int) $m[1] + 3600), $link),
            'expiration retirée' => preg_replace('/_expiration=\d+&?/', '', $link),
            // Un hôte que le site accepte : un autre serait refusé avant la signature, avec un 400.
            'autre hôte' => str_replace('rendez-vous.example.com', 'localhost', $link),
        };
        $this->assertNotSame($link, $changed);

        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, $changed);

            $this->assertResponseStatusCodeSame(404);
            $this->assertSelectorTextSame('h1', 'Cette page n\'existe pas.');
            $this->assertNoTechnicalDetail();
        }
        $this->assertNothingIsCancelled($appointment);
        $this->assertNothingIsCancelled($other);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function changes(): iterable
    {
        yield 'autre id' => ['autre id'];
        yield 'id démesuré' => ['id démesuré'];
        yield 'sans signature' => ['sans signature'];
        yield 'sans paramètre' => ['sans paramètre'];
        yield 'signature fausse' => ['signature fausse'];
        yield 'expiration modifiée' => ['expiration modifiée'];
        yield 'expiration retirée' => ['expiration retirée'];
        yield 'autre hôte' => ['autre hôte'];
    }

    public function testDeletedAppointmentIsNotFound(): void
    {
        $appointment = $this->createAppointment();
        $link = $this->linkFor($appointment);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->remove($entityManager->find(Appointment::class, $appointment->getId()));
        $entityManager->flush();

        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, $link);

            $this->assertResponseStatusCodeSame(404);
            $this->assertSelectorTextSame('h1', 'Cette page n\'existe pas.');
        }
        $this->assertQueuedMessageCount(0, 'async');
    }

    public function testExpiredLink(): void
    {
        $appointment = $this->createAppointment();
        $link = $this->linkFor($appointment);

        self::mockTime('2027-01-05 07:59:59 UTC');
        $this->client->request('GET', $link);
        $this->assertResponseIsSuccessful();

        self::mockTime('2027-01-05 08:00 UTC');
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, $link);

            $this->assertResponseStatusCodeSame(403);
            $this->assertSelectorTextSame('h1', 'Ce lien n\'est plus valable : le rendez-vous a commencé.');
            $this->assertSelectorExists('link[href="/css/app.css"]');
            $this->assertSelectorExists('main a[href="/"]');
            $this->assertNoTechnicalDetail();
        }
        $this->assertNothingIsCancelled($appointment);
    }

    /**
     * Le lien reçu par la personne, lu dans l'email de confirmation.
     */
    private function linkFor(Appointment $appointment): string
    {
        static::getContainer()->get(MessageBusInterface::class)->dispatch(new SendConfirmation((int) $appointment->getId()));
        $this->consumeQueuedMessages('async');
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);

        return (string) (new Crawler((string) $email->getHtmlBody()))->filter('a[href*="/annuler/"]')->attr('href');
    }

    private function assertNothingIsCancelled(Appointment $appointment): void
    {
        $this->assertFalse($this->findAppointment((int) $appointment->getId())?->isCancelled());
        $this->assertQueuedMessageCount(0, 'async');
    }

    private function assertNoTechnicalDetail(): void
    {
        $html = (string) $this->client->getResponse()->getContent();
        foreach (['Exception', 'Forbidden', 'Not Found', 'URI', 'Symfony', 'vendor/', '_hash'] as $detail) {
            $this->assertStringNotContainsString($detail, $html);
        }
    }
}
