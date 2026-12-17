<?php

namespace App\Tests\Controller;

use App\Tests\AppointmentTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CalendarTest extends WebTestCase
{
    use AppointmentTrait;
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime('2027-01-04 10:00 UTC');
        $this->client = static::createClient();
    }

    #[DataProvider('seasons')]
    public function testFreeSlotsAreShownInParisTime(string $now, string $day, string $key): void
    {
        self::mockTime($now);

        $crawler = $this->client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Choisissez un créneau.');
        $this->assertSelectorTextContains('main', 'Heures de Paris.');
        $this->assertSelectorTextNotContains('main', 'Complet ce jour-là.');
        $this->assertCount(10, $crawler->filter('h2'));
        $this->assertCount(120, $crawler->filter('main a'));
        $this->assertSame($day, $crawler->filter('h2')->first()->text());
        $first = $crawler->filter('main a')->first();
        $this->assertSame('9 h 00', $first->text());
        $this->assertSame("$day, 9 h 00", $first->attr('aria-label'));
        $this->assertSame("/reserver/$key", $first->attr('href'));
        $this->assertSame('16 h 30', $crawler->filter('main a')->eq(11)->text());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function seasons(): iterable
    {
        yield 'hiver' => ['2027-01-04 10:00 UTC', 'mardi 5 janvier', '20270105T080000Z'];
        yield 'été' => ['2027-07-05 10:00 UTC', 'mardi 6 juillet', '20270706T070000Z'];
    }

    public function testTakenSlotIsNotOfferedAndCancelledSlotIs(): void
    {
        $this->createAppointment('2027-01-05 08:00');
        $this->createAppointment('2027-01-05 08:30', cancelled: true);
        // Le dernier créneau du calendrier : la fin de la période lue en base est comprise.
        $this->createAppointment('2027-01-18 15:30');

        $crawler = $this->client->request('GET', '/');

        $this->assertSelectorNotExists('a[href="/reserver/20270105T080000Z"]');
        $this->assertSelectorExists('a[href="/reserver/20270105T083000Z"]');
        $this->assertSelectorNotExists('a[href="/reserver/20270118T153000Z"]');
        $this->assertCount(118, $crawler->filter('main a'));
        // La page ne dit rien des personnes qui ont réservé.
        $this->assertStringNotContainsString('Camille', (string) $this->client->getResponse()->getContent());
    }

    public function testFullDayIsStillShown(): void
    {
        foreach (['08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30'] as $time) {
            $this->createAppointment('2027-01-05 '.$time);
        }

        $crawler = $this->client->request('GET', '/');

        $tuesday = $crawler->filter('main section')->first();
        $this->assertSame('mardi 5 janvier', $tuesday->filter('h2')->text());
        $this->assertStringContainsString('Complet ce jour-là.', $tuesday->text());
        $this->assertCount(0, $tuesday->filter('a'));
        $this->assertSame(1, substr_count($crawler->filter('main')->text(), 'Complet ce jour-là.'));
    }
}
