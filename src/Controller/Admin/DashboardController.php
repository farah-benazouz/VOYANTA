<?php

namespace App\Controller\Admin;

use App\Service\TableauDeBordService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Tableau de bord d'administration (cahier 4.10).
 */
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractController
{
    #[Route('/admin', name: 'app_admin_dashboard', methods: ['GET'])]
    public function index(TableauDeBordService $tableauDeBord): Response
    {
        return $this->render('admin/dashboard/index.html.twig', [
            'indicateurs' => $tableauDeBord->indicateurs(),
            'par_mois' => $tableauDeBord->reservationsParMois(),
            'par_statut' => $tableauDeBord->reservationsParStatut(),
            'top_destinations' => $tableauDeBord->destinationsLesPlusReservees(),
            'dernieres' => $tableauDeBord->dernieresReservations(),
        ]);
    }
}
