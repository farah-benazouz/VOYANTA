<?php

namespace App\Form;

use App\Entity\Utilisateur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Profil : informations personnelles et photo. Préférences et budget seulement pour un voyageur.
 * L'email, le rôle et le mot de passe ne sont pas modifiables ici.
 */
final class ProfilType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'family-name'],
            ])
            ->add('prenom', TextType::class, [
                'label' => 'Prénom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'given-name'],
            ])
            ->add('telephone', TelType::class, [
                'label' => 'Téléphone',
                'required' => false,
                'attr' => ['autocomplete' => 'tel', 'placeholder' => '+216 20 000 000'],
            ])
            ->add('photo', FileType::class, [
                'label' => 'Photo de profil',
                'mapped' => false,
                'required' => false,
                'help' => 'JPG, PNG ou WebP, 2 Mo maximum.',
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
                'constraints' => [
                    new Assert\File(
                        maxSize: '2M',
                        extensions: ['jpg', 'jpeg', 'png', 'webp'],
                        maxSizeMessage: 'La photo ne doit pas dépasser {{ limit }} {{ suffix }}.',
                        extensionsMessage: 'Formats acceptés : JPG, PNG ou WebP.',
                    ),
                ],
            ]);

        if ($options['est_voyageur']) {
            $builder
                ->add('preferences', TextareaType::class, [
                    'label' => 'Préférences de voyage',
                    'required' => false,
                    'help' => 'Par exemple : plage, culture, randonnée…',
                    'attr' => ['rows' => 3],
                ])
                ->add('budgetMax', NumberType::class, [
                    'label' => 'Budget maximum par voyage',
                    'required' => false,
                    'input' => 'string',
                    'scale' => 2,
                    'html5' => true,
                    'attr' => ['min' => 0, 'step' => '0.01'],
                ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Utilisateur::class,
            'est_voyageur' => false,
            'csrf_token_id' => 'profil',
        ]);
        $resolver->setAllowedTypes('est_voyageur', 'bool');
    }
}
