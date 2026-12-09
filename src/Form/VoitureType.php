<?php

namespace App\Form;

use App\Entity\Voiture;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class VoitureType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            ->add('marque', TextType::class, ['attr' => ['placeholder' => 'ex : Renault']])
            ->add('modele', TextType::class, ['label' => 'Modèle', 'attr' => ['placeholder' => 'ex : Clio']])
            ->add('matricule', TextType::class, ['attr' => ['placeholder' => 'ex : 215 TU 4521']])
            ->add('nbPlaces', IntegerType::class, [
                'label' => 'Places passagers',
                'help' => 'Sans compter le conducteur (1 à 8).',
                'attr' => ['min' => 1, 'max' => 8],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => Voiture::class,
        ]);
    }
}
