<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\NotNull;

class PhotoProfilType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder->add('photo', FileType::class, [
            'label' => 'Nouvelle photo',
            'mapped' => false,
            'attr' => ['accept' => 'image/*'],
            'constraints' => [
                new NotNull(['message' => 'Choisissez une image.']),
                new Image([
                    'maxSize' => '2M',
                    'mimeTypes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
                    'mimeTypesMessage' => 'Formats acceptés : JPEG, PNG, WebP, GIF.',
                    'maxSizeMessage' => 'Image trop lourde (2 Mo max.).',
                ]),
            ],
        ]);
    }
}
