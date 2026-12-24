<?php

namespace App\Form\Admin;

use App\Entity\Destination;
use App\Entity\OffreVoyage;
use App\Offre\TypeOffre;
use App\Repository\DestinationRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Offre en administration. Le statut n'y figure pas : il change par les actions Publier et Archiver.
 */
final class OffreVoyageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, ['label' => 'Titre', 'empty_data' => ''])
            ->add('destination', EntityType::class, [
                'label' => 'Destination',
                'class' => Destination::class,
                'choice_label' => static fn (Destination $d): string => sprintf('%s (%s)', $d->getNom(), $d->getPays()),
                'query_builder' => static fn (DestinationRepository $r) => $r->createQueryBuilder('d')->orderBy('d.nom', 'ASC'),
                'placeholder' => 'Choisir une destination',
            ])
            ->add('description', TextareaType::class, ['label' => 'Description', 'empty_data' => '', 'attr' => ['rows' => 5]])
            ->add('prix', NumberType::class, [
                'label' => 'Prix par voyageur',
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'attr' => ['min' => '0.01', 'step' => '0.01'],
            ])
            ->add('dateDepart', DateType::class, [
                'label' => 'Date de départ',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('dateRetour', DateType::class, [
                'label' => 'Date de retour',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('placesDisponibles', IntegerType::class, [
                'label' => 'Places disponibles',
                'attr' => ['min' => 0],
            ])
            ->add('disponibilite', CheckboxType::class, [
                'label' => 'Disponible à la réservation',
                'required' => false,
            ])
            ->add('nouvelleImage', FileType::class, [
                'label' => $options['image_existante'] ? 'Remplacer l\'image' : 'Image',
                'mapped' => false,
                'required' => false,
                'help' => 'JPG, PNG ou WebP, 2 Mo maximum. Sans image, celle de la destination est utilisée.',
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
                'constraints' => [
                    new Assert\File(
                        maxSize: '2M',
                        extensions: ['jpg', 'jpeg', 'png', 'webp'],
                        maxSizeMessage: 'L\'image doit faire au plus {{ limit }} {{ suffix }}.',
                        extensionsMessage: 'Formats acceptés : JPG, PNG ou WebP.',
                    ),
                ],
            ]);

        // Liste fermée, vérifiée côté serveur par le ChoiceType. Une offre plus ancienne qui porte
        // un type hors liste le garde comme choix possible : elle reste modifiable sans le perdre.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $typeActuel = $event->getData()?->getType();
            $choix = [
                'Packs' => self::choix(TypeOffre::packs()),
                'Types' => self::choix(TypeOffre::classiques()),
            ];
            if ($typeActuel !== null && $typeActuel !== '' && !TypeOffre::existe($typeActuel)) {
                $choix['Ancien type'] = [$typeActuel => $typeActuel];
            }

            $event->getForm()->add('type', ChoiceType::class, [
                'label' => 'Type d\'offre',
                'placeholder' => 'Choisir un type',
                'choices' => $choix,
                'invalid_message' => 'Choisissez un type de la liste.',
            ]);
        });

        if ($options['image_existante']) {
            $builder->add('retirerImage', CheckboxType::class, [
                'label' => 'Retirer l\'image actuelle (celle de la destination sera affichée)',
                'mapped' => false,
                'required' => false,
            ]);
        }
    }

    /**
     * @param array<string, string> $types
     *
     * @return array<string, string>
     */
    private static function choix(array $types): array
    {
        return array_combine(array_values($types), array_values($types));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => OffreVoyage::class,
            'image_existante' => false,
            'csrf_token_id' => 'admin_offre',
        ]);
        $resolver->setAllowedTypes('image_existante', 'bool');
    }
}
