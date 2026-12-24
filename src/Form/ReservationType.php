<?php

namespace App\Form;

use App\Service\ReservationService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Seul le nombre de voyageurs est saisi : le montant, le statut et la date sont calculés par ReservationService.
 */
final class ReservationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('nombreVoyageurs', IntegerType::class, [
            'label' => 'Nombre de voyageurs',
            'data' => $options['voyageurs_defaut'],
            'attr' => ['min' => 1, 'max' => min($options['places'], ReservationService::VOYAGEURS_MAX)],
            'invalid_message' => 'Indiquez un nombre entier de voyageurs.',
            'constraints' => [
                new Assert\NotBlank(message: 'Indiquez le nombre de voyageurs.'),
                new Assert\Range(
                    notInRangeMessage: 'Le nombre de voyageurs doit être compris entre {{ min }} et {{ max }}.',
                    min: 1,
                    max: ReservationService::VOYAGEURS_MAX,
                ),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'csrf_token_id' => 'reserver',
            'places' => ReservationService::VOYAGEURS_MAX,
            'voyageurs_defaut' => 1,
        ]);
        $resolver->setAllowedTypes('places', 'int');
        $resolver->setAllowedTypes('voyageurs_defaut', 'int');
    }
}
