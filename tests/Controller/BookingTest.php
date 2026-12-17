<?php

namespace App\Tests\Controller;

use App\Entity\Appointment;
use App\Message\SendConfirmation;
use App\Message\SendReminder;
use App\Repository\AppointmentRepository;
use App\Tests\AppointmentTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class BookingTest extends WebTestCase
{
    use AppointmentTrait;
    use ClockSensitiveTrait;
    use MessengerAssertionsTrait;

    /** Le mercredi 6 janvier 2027 à 9 h, heure de Paris. */
    private const URL = '/reserver/20270106T080000Z';
    private const VALID = ['name' => 'Léa Martin', 'email' => 'lea@example.com', '_token' => 'csrf-token'];
    private const SAME_ORIGIN = ['HTTP_SEC_FETCH_SITE' => 'same-origin'];
    private const TAKEN = 'Ce créneau n\'est plus libre. Si vous venez de le réserver, regardez vos emails. Sinon, choisissez un autre créneau.';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime('2027-01-04 10:00 UTC');
        $this->client = static::createClient();
        $this->clearBookingLimit();
    }

    public function testBook(): void
    {
        $this->client->request('GET', self::URL);
        $this->assertSelectorTextSame('h1', 'Réserver le mercredi 6 janvier à 9 h 00');
        $this->assertSelectorTextContains('main', 'Heures de Paris.');

        $this->client->submitForm('Réserver', ['booking[name]' => "\u{00A0} Léa Martin  ", 'booking[email]' => ' lea@example.com ']);

        $this->assertResponseRedirects('/reservation-enregistree', 303);
        $this->assertSame(1, $this->countAppointments());
        $appointment = static::getContainer()->get(AppointmentRepository::class)->findOneBy([]);
        $this->assertInstanceOf(Appointment::class, $appointment);
        $this->assertSame('Léa Martin', $appointment->getName());
        $this->assertSame('lea@example.com', $appointment->getEmail());
        $this->assertSame('2027-01-06T08:00:00+00:00', $appointment->getStartsAt()->format(\DATE_ATOM));
        $this->assertQueuedMessageCount(2, 'async');
        $this->assertQueuedMessageCount(1, 'async', SendConfirmation::class);
        $this->assertQueuedMessageCount(1, 'async', SendReminder::class);
        $this->assertEquals(new SendConfirmation((int) $appointment->getId()), $this->getQueuedMessages('async')[0]->getMessage());
    }

    public function testLastPageCanBeReloadedAndNamesNobody(): void
    {
        $this->client->request('GET', self::URL);
        $this->client->submitForm('Réserver', ['booking[name]' => 'Léa Martin', 'booking[email]' => 'lea@example.com']);

        // Suivre la redirection, puis recharger.
        foreach ([1, 2] as $_) {
            $this->client->request('GET', '/reservation-enregistree');

            $this->assertResponseIsSuccessful();
            $this->assertSelectorTextSame('h1', 'Rendez-vous enregistré.');
            $this->assertSelectorTextContains('main', 'Vous recevrez un email de confirmation dans quelques minutes.');
            $html = (string) $this->client->getResponse()->getContent();
            $this->assertStringNotContainsString('Martin', $html);
            $this->assertStringNotContainsString('lea@', $html);
        }
        $this->assertSame(1, $this->countAppointments());
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidData')]
    public function testInvalidDataIsRefused(array $data, string $message): void
    {
        $data += self::VALID;

        $this->post($data);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorCount(1, '.form-errors li');
        $this->assertSelectorTextSame('.form-errors li', 'Erreur : '.$message);
        $this->assertNothingIsSaved();
        // La saisie est gardée ; un tableau ou de l'UTF-8 invalide ne peut pas être réaffiché.
        foreach (['name', 'email'] as $field) {
            if (\is_string($data[$field]) && mb_check_encoding($data[$field], 'UTF-8') && !str_contains($data[$field], "\0")) {
                $this->assertInputValueSame("booking[$field]", trim($data[$field]));
            }
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidData(): iterable
    {
        $characters = 'Ce champ contient des caractères non autorisés.';
        $email = 'Cette adresse email n\'est pas valide.';

        yield 'nom vide' => [['name' => ''], 'Écrivez votre nom.'];
        yield 'nom fait d\'espaces' => [['name' => '   '], 'Écrivez votre nom.'];
        yield 'nom trop long' => [['name' => str_repeat('é', 101)], 'Le nom ne doit pas dépasser 100 caractères.'];
        yield 'nom en UTF-8 invalide' => [['name' => "L\xE9a"], $characters];
        yield 'nom avec octet nul' => [['name' => "L\0a"], $characters];
        yield 'nom sur deux lignes' => [['name' => "Léa\nBcc: x@example.com"], $characters];
        yield 'nom en tableau' => [['name' => ['Léa']], $characters];
        yield 'email vide' => [['email' => ''], 'Écrivez votre adresse email.'];
        yield 'email sans arobase' => [['email' => 'lea'], $email];
        // Le navigateur accepte ces deux adresses, mais Mailer refuserait de leur écrire.
        yield 'email avec deux points de suite' => [['email' => 'lea..martin@example.com'], $email];
        yield 'email qui commence par un point' => [['email' => '.lea@example.com'], $email];
        yield 'email de 181 caractères' => [['email' => self::emailOf(181)], $email];
        yield 'email démesuré' => [['email' => str_repeat('a', 5000).'@example.com'], $email];
        yield 'email sur deux lignes' => [['email' => "lea@example.com\nBcc: x@example.com"], $email];
    }

    public function testLongestValuesAreAccepted(): void
    {
        $this->post(['name' => str_repeat('é', 100), 'email' => self::emailOf(180)] + self::VALID);

        $this->assertResponseRedirects('/reservation-enregistree', 303);
        $this->assertSame(1, $this->countAppointments());
    }

    public function testEmptyRequestIsRefused(): void
    {
        $this->client->request('POST', self::URL, server: self::SAME_ORIGIN);

        $this->assertResponseStatusCodeSame(422);
        $this->assertNothingIsSaved();
    }

    #[DataProvider('unknownSlots')]
    public function testUnknownSlotIsNotFound(string $slot): void
    {
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, '/reserver/'.$slot, 'POST' === $method ? ['booking' => self::VALID] : [], server: self::SAME_ORIGIN);

            $this->assertResponseStatusCodeSame(404);
        }
        $this->assertNothingIsSaved();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownSlots(): iterable
    {
        yield 'texte' => ['x'];
        yield 'aujourd\'hui' => ['20270104T130000Z'];
        yield 'dimanche' => ['20270110T080000Z'];
        yield 'hors horaires' => ['20270105T120000Z'];
        yield 'au-delà de 14 jours' => ['20270119T080000Z'];
        yield 'UTF-8 invalide' => ['%E9'];
    }

    public function testTakenSlotIsExplained(): void
    {
        $form = $this->client->request('GET', self::URL)->selectButton('Réserver')->form(['booking[name]' => 'Léa Martin', 'booking[email]' => 'lea@example.com']);

        // Le même formulaire envoyé deux fois, comme un double clic sans JavaScript.
        $this->client->submit($form);
        $this->assertResponseRedirects('/reservation-enregistree', 303);
        $this->client->submit($form);

        $this->assertSlotIsExplainedAsTaken();
        $this->assertSame(1, $this->countAppointments());
        $this->assertQueuedMessageCount(1, 'async', SendConfirmation::class);
    }

    public function testTakenSlotIsExplainedBeforeTheFormIsFilled(): void
    {
        $this->createAppointment('2027-01-06 08:00');

        $this->client->request('GET', self::URL);

        $this->assertSlotIsExplainedAsTaken();
    }

    public function testTakenSlotIsExplainedEvenWithInvalidData(): void
    {
        $this->createAppointment('2027-01-06 08:00');

        $this->post(['name' => ''] + self::VALID);

        $this->assertSlotIsExplainedAsTaken();
    }

    public function testSlotTakenAtTheLastMomentIsExplained(): void
    {
        $this->createAppointment('2027-01-06 08:00');
        // Une autre personne réserve entre la lecture du créneau et l'enregistrement : la lecture l'a vu libre.
        $tooEarly = $this->createStub(AppointmentRepository::class);
        $tooEarly->method('takenStarts')->willReturn([]);
        static::ensureKernelShutdown();
        $this->client = static::createClient();
        static::getContainer()->set(AppointmentRepository::class, $tooEarly);

        $this->post(self::VALID);

        $this->assertSlotIsExplainedAsTaken();
        $this->assertSame(1, $this->countAppointments());
        $this->assertQueuedMessageCount(0, 'async');
    }

    public function testCancelledSlotCanBeBooked(): void
    {
        $this->createAppointment('2027-01-06 08:00', cancelled: true);

        $this->post(self::VALID);

        $this->assertResponseRedirects('/reservation-enregistree', 303);
        $this->assertSame(2, $this->countAppointments());
    }

    public function testForgedRequestIsRefused(): void
    {
        $this->post(self::VALID, server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('.form-errors[role="alert"]', 'Erreur : Le formulaire a expiré, réessayez.');
        $this->assertInputValueSame('booking[name]', 'Léa Martin');
        $this->assertNothingIsSaved();
    }

    public function testTooManyBookingsAreLimited(): void
    {
        // Chaque envoi vise un autre créneau : la limite suit l'adresse IP, pas la page.
        $links = $this->client->request('GET', '/')->filter('main a')->extract(['href']);
        foreach (\array_slice($links, 0, 20) as $url) {
            $this->post(self::VALID, $url);
            $this->assertResponseRedirects('/reservation-enregistree', 303);
        }

        $this->post(self::VALID, $links[20]);

        $this->assertResponseStatusCodeSame(429);
        $this->assertResponseHasHeader('Retry-After');
        $this->assertSelectorTextSame('h1', 'Trop de demandes.');
        $this->assertSelectorExists('html[lang="fr"]');
        $this->assertSame(20, $this->countAppointments());
        $this->assertQueuedMessageCount(20, 'async', SendConfirmation::class);

        // La lecture n'est pas limitée, ni les autres visiteurs.
        $this->client->request('GET', $links[20]);
        $this->assertResponseIsSuccessful();
        $this->post(self::VALID, $links[20], ['REMOTE_ADDR' => '192.0.2.7'] + self::SAME_ORIGIN);
        $this->assertResponseRedirects('/reservation-enregistree', 303);
    }

    /**
     * Sans verrou, deux envois simultanés lisent le même compteur, et la limite est dépassée.
     */
    public function testLimitIsCountedUnderALock(): void
    {
        $store = new class extends InMemoryStore {
            public int $saved = 0;

            public function save(Key $key): void
            {
                parent::save($key);
                ++$this->saved;
            }
        };
        static::getContainer()->set('lock.default.factory', new LockFactory($store));

        $this->post(self::VALID);
        $this->assertResponseRedirects('/reservation-enregistree', 303);
        $this->assertSame(1, $store->saved);
    }

    public function testIpv6NetworkSharesOneLimit(): void
    {
        // Un visiteur en IPv6 reçoit en général tout un réseau /64 : changer d'adresse dedans ne suffit pas.
        for ($i = 1; $i <= 20; ++$i) {
            $this->post([], server: ['REMOTE_ADDR' => '2001:db8::'.$i] + self::SAME_ORIGIN);
            $this->assertResponseStatusCodeSame(422);
        }

        $this->post([], server: ['REMOTE_ADDR' => '2001:db8::ffff'] + self::SAME_ORIGIN);
        $this->assertResponseStatusCodeSame(429);

        $this->post([], server: ['REMOTE_ADDR' => '2001:db8:0:1::1'] + self::SAME_ORIGIN);
        $this->assertResponseStatusCodeSame(422);
    }

    public function testNameIsShownAsText(): void
    {
        $name = '<img src=x onerror=alert(1)>';

        $this->post(['name' => $name, 'email' => 'lea'] + self::VALID);

        $this->assertResponseStatusCodeSame(422);
        $this->assertInputValueSame('booking[name]', $name);
        $this->assertSelectorNotExists('main img');
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $server
     */
    private function post(array $data, string $url = self::URL, array $server = self::SAME_ORIGIN): void
    {
        $this->client->request('POST', $url, ['booking' => $data], server: $server);
    }

    /**
     * Une adresse valide de la longueur voulue : 63 caractères au plus entre deux points.
     */
    private static function emailOf(int $length): string
    {
        $email = 'a@'.str_repeat(str_repeat('b', 50).'.', 3);

        return $email.str_repeat('c', $length - \strlen($email) - 4).'.com';
    }

    private function assertSlotIsExplainedAsTaken(): void
    {
        $this->assertResponseStatusCodeSame(409);
        $this->assertSelectorTextSame('[role="alert"]', self::TAKEN);
        $this->assertSelectorNotExists('form');
        $this->assertSelectorExists('main a[href="/"]');
    }

    private function assertNothingIsSaved(): void
    {
        $this->assertSame(0, $this->countAppointments());
        $this->assertQueuedMessageCount(0, 'async');
    }

    private function countAppointments(): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM appointment');
    }
}
