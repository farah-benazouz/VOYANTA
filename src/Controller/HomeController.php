<?php

namespace App\Controller;

use App\Enum\CategorieDestination;
use App\Offre\TypeOffre;
use App\Repository\DestinationRepository;
use App\Repository\OffreVoyageRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(Request $request, DestinationRepository $destinations, OffreVoyageRepository $offres): Response
    {
        $recherche = mb_substr(trim($request->query->getString('q')), 0, 100);
        $categorie = CategorieDestination::tryFrom($request->query->getString('categorie'));

        return $this->render('home/index.html.twig', [
            'destinations' => $destinations->findMisesEnAvant(8),
            'offres' => $offres->findPubliees($recherche, $categorie, 9),
            'recherche' => $recherche,
            'categorie' => $categorie,
            'categories' => CategorieDestination::cases(),
            // Section « Nos packs » : clé => libellé, et nombre d'offres réservables par pack (une requête).
            'packs' => TypeOffre::packs(),
            'nombres_packs' => $offres->compterReservablesParType(array_values(TypeOffre::packs())),
        ]);
    }
}
