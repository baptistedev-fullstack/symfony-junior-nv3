<?php

namespace App\Tests\Mail;

use App\Booking\CancellationLink;
use App\Mail\AppointmentMailer;
use App\Mail\EmailNotSent;
use App\Tests\AppointmentTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Twig\Error\RuntimeError;

final class EmailNotSentTest extends KernelTestCase
{
    use AppointmentTrait;

    #[DataProvider('errors')]
    public function testAddressesAndLinksAreHidden(string $message, string $expected): void
    {
        $error = EmailNotSent::because(new \LogicException($message, 550));

        $this->assertSame('LogicException : '.$expected, $error->getMessage());
        $this->assertSame(550, $error->getCode());
        // L'erreur d'origine serait enregistrée avec son texte complet.
        $this->assertNull($error->getPrevious());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function errors(): iterable
    {
        yield 'adresse' => ['550 <lea@example.com>: refus', '550 <[adresse masquée]>: refus'];
        yield 'adresse encodée' => ['refus de lea%40example.com ici', 'refus de [adresse masquée] ici'];
        yield 'adresse entre guillemets' => ['code "550", message "550 "lea martin"@example.com refus"', 'code "550", message "550 [adresse masquée] refus"'];
        yield 'lien' => ['voir https://site.example/annuler/1?_hash=abc fin', 'voir [lien masqué] fin'];
        yield 'signature sans protocole' => ['voir /annuler/1?_expiration=5&_hash=abc-_d fin', 'voir /annuler/1?_expiration=5&[signature masquée] fin'];
        yield 'signature encodée' => ['_hash%3Dabc fin', '[signature masquée] fin'];
        yield 'serveur injoignable, texte utile gardé' => ['Connection could not be established with host "ssl://smtp.example.com:465"', 'Connection could not be established with host "ssl://smtp.example.com:465"'];
    }

    public function testTemplateErrorIsHiddenToo(): void
    {
        self::bootKernel();
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new RuntimeError('Valeur inattendue : https://site.example/annuler/1?_hash=abc'));

        $this->expectException(EmailNotSent::class);
        $this->expectExceptionMessage('RuntimeError : Valeur inattendue : [lien masqué]');

        (new AppointmentMailer($mailer, static::getContainer()->get(CancellationLink::class)))->send($this->createAppointment(), 'confirmation', 'Objet');
    }
}
