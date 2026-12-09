<?php

namespace App\Form;

use App\Entity\Trajet;
use App\Entity\User;
use App\Entity\Voiture;
use App\Repository\VoitureRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\GreaterThan;

class TrajetType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        /** @var User $conducteur */
        $conducteur = $options['conducteur'];

        $builder
            ->add('villeDepart', TextType::class, ['label' => 'Ville de départ'])
            ->add('villeArrivee', TextType::class, ['label' => 'Ville d\'arrivée'])
            ->add('dateHeure', DateTimeType::class, [
                'label' => 'Date et heure de départ',
                'widget' => 'single_text',
                'constraints' => [
                    new GreaterThan(['value' => 'now', 'message' => 'La date doit être dans le futur.']),
                ],
            ])
            ->add('prix', NumberType::class, [
                'label' => 'Prix par place (DT)',
                'scale' => 3,
                'html5' => true,
                'attr' => ['min' => 0, 'step' => '0.5'],
            ])
            ->add('placesDisponibles', IntegerType::class, [
                'label' => 'Places proposées',
                'attr' => ['min' => 1],
            ])
            // Liste déroulante : seulement les voitures du conducteur connecté (comme Category dans le TP7)
            ->add('voiture', EntityType::class, [
                'class' => Voiture::class,
                'query_builder' => function (VoitureRepository $repo) use ($conducteur) {
                    return $repo->createQueryBuilder('v')
                        ->andWhere('v.proprietaire = :user')
                        ->setParameter('user', $conducteur)
                        ->orderBy('v.marque', 'ASC');
                },
            ])
            ->add('description', TextareaType::class, [
                'required' => false,
                'attr' => ['rows' => 3, 'placeholder' => 'Point de rendez-vous, bagages, pauses...'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => Trajet::class,
        ]);
        // le controller doit passer l'utilisateur connecté
        $resolver->setRequired('conducteur');
        $resolver->setAllowedTypes('conducteur', User::class);
    }
}
