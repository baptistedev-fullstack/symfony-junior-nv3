<?php

namespace App\Tests\Form;

use App\Tests\AppointmentTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class ThemeTest extends WebTestCase
{
    use AppointmentTrait;
    use ClockSensitiveTrait;

    private const URL = '/reserver/20270106T080000Z';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime('2027-01-04 10:00 UTC');
        $this->client = static::createClient();
        $this->clearBookingLimit();
    }

    public function testErrorIsLinkedToItsField(): void
    {
        $this->client->request('GET', self::URL);

        $crawler = $this->client->submitForm('Réserver', ['booking[name]' => '', 'booking[email]' => 'lea@example.com']);

        $name = $crawler->filter('input[name="booking[name]"]');
        $this->assertSame('true', $name->attr('aria-invalid'));
        $error = $crawler->filter('#'.$name->attr('aria-describedby'));
        // L'erreur est dite par un texte, pas seulement par la couleur.
        $this->assertSame('Erreur : Écrivez votre nom.', $error->text());
        $email = $crawler->filter('input[name="booking[email]"]');
        $this->assertNull($email->attr('aria-invalid'));
        $this->assertNull($email->attr('aria-describedby'));
    }

    public function testFieldsHelpTheBrowser(): void
    {
        $crawler = $this->client->request('GET', self::URL);

        $name = $crawler->filter('input[name="booking[name]"]');
        $this->assertSame(['100', 'name'], [$name->attr('maxlength'), $name->attr('autocomplete')]);
        $email = $crawler->filter('input[name="booking[email]"]');
        $this->assertSame(['email', '180', 'email'], [$email->attr('type'), $email->attr('maxlength'), $email->attr('autocomplete')]);
    }

    public function testFormPageLoadsTheSingleSubmitScript(): void
    {
        $script = $this->client->request('GET', self::URL)->filter('script[src="/js/single-submit.js"]');

        $this->assertCount(1, $script);
        $this->assertNotNull($script->attr('defer'));
        $this->assertFileExists(static::getContainer()->getParameter('kernel.project_dir').'/public/js/single-submit.js');
    }
}
