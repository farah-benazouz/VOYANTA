<?php

namespace App\Controller\Voyageur;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Point d'arrivée du voyageur après connexion.
 */
#[IsGranted('ROLE_VOYAGEUR')]
final class EspaceController extends AbstractController
{
    #[Route('/voyageur', name: 'app_voyageur_espace', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('voyageur/espace.html.twig');
    }
}
