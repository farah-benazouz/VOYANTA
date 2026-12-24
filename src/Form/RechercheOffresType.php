<?php

namespace App\Form;

use App\Offre\TypeOffre;
use App\Recherche\CriteresRechercheOffres;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Recherche et filtres du catalogue public. Formulaire GET sans nom : les critères restent
 * lisibles et partageables dans l'URL (?destination=…&pays=…&prix_min=…&tri=prix_asc).
 * Aucune donnée n'est modifiée, d'où l'absence de jeton CSRF.
 */
final class RechercheOffresType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('destination', SearchType::class, [
                'label' => 'Destination',
                'required' => false,
                'attr' => ['placeholder' => 'Nom ou ville', 'maxlength' => 100],
            ])
            ->add('pays', ChoiceType::class, [
                'label' => 'Pays',
                'required' => false,
                'placeholder' => 'Tous les pays',
                'choices' => array_combine($options['pays'], $options['pays']),
            ])
            ->add('prix_min', NumberType::class, [
                'label' => 'Prix minimum',
                'required' => false,
                'property_path' => 'prixMin',
                'html5' => true,
                'attr' => ['min' => 0, 'step' => 1, 'placeholder' => 'Min'],
                'invalid_message' => 'Le prix minimum doit être un nombre.',
            ])
            ->add('prix_max', NumberType::class, [
                'label' => 'Prix maximum',
                'required' => false,
                'property_path' => 'prixMax',
                'html5' => true,
                'attr' => ['min' => 0, 'step' => 1, 'placeholder' => 'Max'],
                'invalid_message' => 'Le prix maximum doit être un nombre.',
            ])
            ->add('depart_du', DateType::class, [
                'label' => 'Départ à partir du',
                'required' => false,
                'property_path' => 'departDu',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'La date de départ n\'est pas valide.',
            ])
            ->add('retour_au', DateType::class, [
                'label' => 'Retour au plus tard le',
                'required' => false,
                'property_path' => 'retourAu',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'La date de retour n\'est pas valide.',
            ])
            ->add('pack', ChoiceType::class, [
                'label' => 'Pack',
                'required' => false,
                'placeholder' => 'Tous les packs',
                'choices' => array_flip(TypeOffre::packs()),
            ])
            ->add('tri', ChoiceType::class, [
                'label' => 'Trier par',
                'required' => false,
                'placeholder' => 'Date de départ',
                'choices' => [
                    'Prix croissant' => CriteresRechercheOffres::TRI_PRIX_CROISSANT,
                    'Prix décroissant' => CriteresRechercheOffres::TRI_PRIX_DECROISSANT,
                ],
                'invalid_message' => 'Ce tri n\'existe pas.',
            ]);

        // Un pack inconnu dans l'adresse (ancien lien, saisie à la main) est ignoré sans erreur :
        // les autres filtres s'appliquent normalement.
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $donnees = $event->getData();
            if (\is_array($donnees) && \array_key_exists('pack', $donnees)
                && (!\is_string($donnees['pack']) || TypeOffre::libelleDuPack($donnees['pack']) === null)) {
                unset($donnees['pack']);
                $event->setData($donnees);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CriteresRechercheOffres::class,
            'method' => 'GET',
            'csrf_protection' => false,
            // Le paramètre "page" de la pagination n'est pas un champ du formulaire.
            'allow_extra_fields' => true,
            'pays' => [],
        ]);
        $resolver->setAllowedTypes('pays', 'array');
    }

    /**
     * Pas de préfixe : les paramètres de l'URL portent directement le nom des champs.
     */
    public function getBlockPrefix(): string
    {
        return '';
    }
}
