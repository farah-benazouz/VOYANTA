<?php

namespace App\Controller;

use App\Security\RedirectionApresConnexion;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    /**
     * Page de connexion unique. Le traitement du formulaire est fait par form_login (security.yaml).
     */
    #[Route('/connexion', name: 'app_login', methods: ['GET', 'POST'])]
    public function connexion(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute(RedirectionApresConnexion::routeEspace($this->getUser()->getRoles()));
        }

        return $this->render('security/connexion.html.twig', [
            'dernier_email' => $authenticationUtils->getLastUsername(),
            'erreur' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    /**
     * Interceptée par le pare-feu (logout dans security.yaml) : ce code n'est jamais exécuté.
     */
    #[Route('/deconnexion', name: 'app_logout', methods: ['POST'])]
    public function deconnexion(): never
    {
        throw new \LogicException('La déconnexion est gérée par le pare-feu.');
    }
}
