<?php

namespace App\Controller;

use App\Entity\Destination;
use App\Pagination\Pagination;
use App\Repository\AvisRepository;
use App\Repository\DestinationRepository;
use App\Repository\OffreVoyageRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Destinations, accessibles sans connexion.
 */
#[Route('/destinations')]
final class DestinationController extends AbstractController
{
    private const PAR_PAGE = 12;

    #[Route('', name: 'app_destination_index', methods: ['GET'])]
    public function index(Request $request, DestinationRepository $destinations): Response
    {
        return $this->render('destination/index.html.twig', [
            'pagination' => Pagination::depuis($destinations->requetePublique(), $request->query->getInt('page', 1), self::PAR_PAGE),
        ]);
    }

    #[Route('/{id}', name: 'app_destination_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function voir(Destination $destination, OffreVoyageRepository $offres, AvisRepository $avis): Response
    {
        return $this->render('destination/voir.html.twig', [
            'destination' => $destination,
            'offres' => $offres->findVisiblesPourDestination($destination),
            'avis' => $avis->findApprouvesPourDestination($destination),
        ]);
    }
}
