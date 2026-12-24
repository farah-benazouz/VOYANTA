<?php

namespace App\Form;

use App\Entity\Avis;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Note et commentaire uniquement : l'approbation, la date et la réservation sont gérées par AvisService.
 */
final class AvisType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('note', ChoiceType::class, [
                'label' => 'Note',
                'expanded' => true,
                'choices' => [
                    '1 – Décevant' => 1,
                    '2 – Moyen' => 2,
                    '3 – Bien' => 3,
                    '4 – Très bien' => 4,
                    '5 – Excellent' => 5,
                ],
                'invalid_message' => 'Choisissez une note entre 1 et 5.',
            ])
            ->add('commentaire', TextareaType::class, [
                'label' => 'Commentaire',
                'empty_data' => '',
                'attr' => ['rows' => 6, 'maxlength' => 2000],
                'help' => 'Entre 10 et 2000 caractères. Votre prénom et l\'initiale de votre nom seront affichés.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Avis::class,
            'csrf_token_id' => 'avis',
        ]);
    }
}
