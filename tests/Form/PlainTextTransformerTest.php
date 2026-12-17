<?php

namespace App\Tests\Form;

use App\Form\PlainTextTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Exception\TransformationFailedException;

class PlainTextTransformerTest extends TestCase
{
    #[DataProvider('forbidden')]
    public function testForbiddenCharacterIsRefused(string $character): void
    {
        $this->expectException(TransformationFailedException::class);
        $this->expectExceptionMessage('Ce champ contient des caractères non autorisés.');

        (new PlainTextTransformer())->reverseTransform('Lé'.$character.'a');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forbidden(): iterable
    {
        yield 'UTF-8 invalide' => ["\xE9"];
        $codes = [...range(0x00, 0x1F), ...range(0x7F, 0x9F), 0x2028, 0x2029, ...range(0x202A, 0x202E), ...range(0x2066, 0x2069)];
        foreach ($codes as $code) {
            yield sprintf('U+%04X', $code) => [mb_chr($code)];
        }
    }

    #[DataProvider('accepted')]
    public function testOrdinaryTextIsKeptAsIs(string $text): void
    {
        $this->assertSame($text, (new PlainTextTransformer())->reverseTransform($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function accepted(): iterable
    {
        yield 'accents' => ['Léa Müller-Çelik'];
        yield 'emoji composé' => ['👩‍💻'];
        yield 'espace insécable' => ["Léa\u{00A0}Martin"];
        yield 'arabe' => ['ليلى'];
    }
}
