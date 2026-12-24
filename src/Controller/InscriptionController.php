<?php

namespace App\Controller;

use App\Entity\Voyageur;
use App\Form\InscriptionType;
use App\Security\RedirectionApresConnexion;
use App\Service\CompteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class InscriptionController extends AbstractController
{
    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function inscription(Request $request, CompteService $comptes, Security $security): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute(RedirectionApresConnexion::routeEspace($this->getUser()->getRoles()));
        }

        $voyageur = new Voyageur();
        $form = $this->createForm(InscriptionType::class, $voyageur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $comptes->inscrire($voyageur, $form->get('motDePasseEnClair')->getData());

            // Connexion directe après l'inscription.
            $security->login($voyageur, 'form_login', 'main');
            $this->addFlash('success', sprintf('Bienvenue %s, votre compte voyageur est créé.', $voyageur->getPrenom()));

            return $this->redirectToRoute('app_voyageur_espace');
        }

        return $this->render('security/inscription.html.twig', [
            'form' => $form,
        ]);
    }
}
