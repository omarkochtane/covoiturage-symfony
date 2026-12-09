<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom complet',
            ])
            ->add('email', EmailType::class)
            ->add('telephone', TelType::class, [
                'label' => 'Téléphone',
                'required' => false,
            ])
            // "mapped => false" : ce champ n'existe pas tel quel dans User,
            // on le transforme nous-mêmes en rôles dans le controller.
            ->add('profil', ChoiceType::class, [
                'label' => 'Je veux être',
                'mapped' => false,
                'expanded' => true,
                'multiple' => true,
                'choices' => [
                    'Passager (je réserve des trajets)' => User::ROLE_PASSAGER,
                    'Conducteur (je publie des trajets)' => User::ROLE_CONDUCTEUR,
                ],
                'data' => [User::ROLE_PASSAGER],
                'constraints' => [
                    new Count(['min' => 1, 'minMessage' => 'Choisis au moins un profil.']),
                ],
            ])
            // Mot de passe en clair : jamais enregistré tel quel, on le hashe dans le controller.
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'first_options' => ['label' => 'Mot de passe'],
                'second_options' => ['label' => 'Confirmer le mot de passe'],
                'invalid_message' => 'Les deux mots de passe ne sont pas identiques.',
                'constraints' => [
                    new NotBlank(['message' => 'Entre un mot de passe.']),
                    new Length(['min' => 6, 'minMessage' => 'Au moins {{ limit }} caractères.', 'max' => 4096]),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
