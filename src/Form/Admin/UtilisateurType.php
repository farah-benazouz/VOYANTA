<?php

namespace App\Form\Admin;

use App\Entity\Administrateur;
use App\Entity\Utilisateur;
use App\Entity\Voyageur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Modification d'un compte par l'administrateur.
 * Ni type, ni rôle, ni mot de passe : le type dépend de l'héritage Doctrine et le mot de passe
 * n'est modifiable que par son titulaire.
 */
final class UtilisateurType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('prenom', TextType::class, ['label' => 'Prénom', 'empty_data' => ''])
            ->add('nom', TextType::class, ['label' => 'Nom', 'empty_data' => ''])
            ->add('email', EmailType::class, ['label' => 'Adresse e-mail', 'empty_data' => ''])
            ->add('telephone', TelType::class, ['label' => 'Téléphone', 'required' => false]);

        $utilisateur = $options['data'] ?? null;
        if ($utilisateur instanceof Voyageur) {
            $builder
                ->add('preferences', TextareaType::class, ['label' => 'Préférences de voyage', 'required' => false, 'attr' => ['rows' => 3]])
                ->add('budgetMax', NumberType::class, [
                    'label' => 'Budget maximum',
                    'required' => false,
                    'input' => 'string',
                    'scale' => 2,
                    'html5' => true,
                    'attr' => ['min' => 0, 'step' => '0.01'],
                ]);
        }
        if ($utilisateur instanceof Administrateur) {
            $builder->add('poste', TextType::class, ['label' => 'Poste', 'required' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Utilisateur::class,
            'csrf_token_id' => 'admin_utilisateur',
        ]);
    }
}
