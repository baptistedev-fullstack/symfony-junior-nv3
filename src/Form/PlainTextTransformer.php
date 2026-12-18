<?php

namespace App\Form;

use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;

/**
 * Refuse, sans les modifier, l'UTF-8 invalide, les caractères de contrôle (dont l'octet nul,
 * que PostgreSQL ne peut pas stocker), les retours à la ligne et les caractères qui inversent
 * le sens de lecture : avec eux, un nom pourrait s'afficher autrement qu'il n'est écrit.
 *
 * Les autres caractères invisibles restent permis : ils relient les emojis composés, comme 👩‍💻.
 *
 * @implements DataTransformerInterface<mixed, mixed>
 */
final class PlainTextTransformer implements DataTransformerInterface
{
    private const FORBIDDEN = '/[\p{Cc}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    public const MESSAGE = 'Ce champ contient des caractères non autorisés.';

    public function transform(mixed $value): mixed
    {
        return $value;
    }

    public function reverseTransform(mixed $value): mixed
    {
        if (\is_string($value) && (!mb_check_encoding($value, 'UTF-8') || preg_match(self::FORBIDDEN, $value))) {
            throw new TransformationFailedException(self::MESSAGE);
        }

        return $value;
    }
}
