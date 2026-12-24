<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Entity\Voyageur;
use App\Form\ChangementMotDePasseType;
use App\Form\ProfilType;
use App\Service\CompteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ProfilController extends AbstractController
{
    /**
     * Deux formulaires indépendants sur la même page : profil et mot de passe.
     * Chacun a son propre nom, donc un seul est traité par requête.
     */
    #[Route('/profil', name: 'app_profil', methods: ['GET', 'POST'])]
    public function index(Request $request, #[CurrentUser] Utilisateur $utilisateur, CompteService $comptes): Response
    {
        $formProfil = $this->createForm(ProfilType::class, $utilisateur, [
            'est_voyageur' => $utilisateur instanceof Voyageur,
        ]);
        $formProfil->handleRequest($request);

        if ($formProfil->isSubmitted() && $formProfil->isValid()) {
            $comptes->mettreAJourProfil($utilisateur, $formProfil->get('photo')->getData());
            $this->addFlash('success', 'Votre profil a été mis à jour.');

            return $this->redirectToRoute('app_profil');
        }

        $formMotDePasse = $this->createForm(ChangementMotDePasseType::class);
        $formMotDePasse->handleRequest($request);

        if ($formMotDePasse->isSubmitted() && $formMotDePasse->isValid()) {
            $comptes->changerMotDePasse($utilisateur, $formMotDePasse->get('nouveauMotDePasse')->getData());
            $this->addFlash('success', 'Votre mot de passe a été modifié.');

            return $this->redirectToRoute('app_profil');
        }

        return $this->render('profil/index.html.twig', [
            'form_profil' => $formProfil,
            'form_mot_de_passe' => $formMotDePasse,
        ]);
    }
}
