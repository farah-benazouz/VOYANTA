<?php

namespace App\Form\Admin;

use App\Entity\Destination;
use App\Enum\CategorieDestination;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Destination en administration. noteMoyenne n'y figure pas : elle est calculée, jamais saisie.
 */
final class DestinationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, ['label' => 'Nom', 'empty_data' => ''])
            ->add('ville', TextType::class, ['label' => 'Ville', 'empty_data' => ''])
            ->add('pays', TextType::class, ['label' => 'Pays', 'empty_data' => ''])
            ->add('categorie', EnumType::class, [
                'label' => 'Catégorie',
                'class' => CategorieDestination::class,
                'choice_label' => static fn (CategorieDestination $c): string => $c->label(),
                'placeholder' => 'Choisir une catégorie',
            ])
            ->add('localisation', TextType::class, [
                'label' => 'Localisation',
                'required' => false,
                'help' => 'Coordonnées ou adresse, par exemple « 33.8076, 10.8451 ».',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 5],
            ])
            ->add('nouvellesImages', FileType::class, [
                'label' => 'Ajouter des images',
                'mapped' => false,
                'required' => false,
                'multiple' => true,
                'help' => 'Plusieurs fichiers possibles. JPG, PNG ou WebP, 2 Mo maximum chacun.',
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
                'constraints' => [
                    new Assert\Count(max: 10, maxMessage: 'Envoyez au plus {{ limit }} images à la fois.'),
                    new Assert\All([
                        new Assert\File(
                            maxSize: '2M',
                            extensions: ['jpg', 'jpeg', 'png', 'webp'],
                            maxSizeMessage: 'Chaque image doit faire au plus {{ limit }} {{ suffix }}.',
                            extensionsMessage: 'Formats acceptés : JPG, PNG ou WebP.',
                        ),
                    ]),
                ],
            ]);

        if ($options['images_existantes'] !== []) {
            $builder->add('imagesARetirer', ChoiceType::class, [
                'label' => 'Images à retirer',
                'mapped' => false,
                'required' => false,
                'multiple' => true,
                'expanded' => true,
                'choices' => array_combine($options['images_existantes'], $options['images_existantes']),
                'help' => 'Les images cochées seront supprimées à l\'enregistrement.',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Destination::class,
            'images_existantes' => [],
            'csrf_token_id' => 'admin_destination',
        ]);
        $resolver->setAllowedTypes('images_existantes', 'array');
    }
}
