<?php

namespace App\Form\Extension;

use App\Form\PlainTextTransformer;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Tous les champs texte (TextType et ses types enfants, comme EmailType) refusent les saisies altérées.
 *
 * TextareaType hérite aussi de TextType : une zone de texte refuserait ici les retours à la ligne.
 */
final class PlainTextExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [TextType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addViewTransformer(new PlainTextTransformer());
    }
}
