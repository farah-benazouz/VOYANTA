<?php

namespace App\Controller\Admin;

use App\Entity\Paiement;
use App\Enum\StatutPaiement;
use App\Pagination\Pagination;
use App\Repository\PaiementRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Paiements simulés : consultation seule.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/paiements')]
final class PaiementController extends AbstractController
{
    #[Route('', name: 'app_admin_paiement_index', methods: ['GET'])]
    public function index(Request $request, PaiementRepository $paiements): Response
    {
        $statut = StatutPaiement::tryFrom($request->query->getString('statut'));

        return $this->render('admin/paiement/index.html.twig', [
            'pagination' => Pagination::depuis($paiements->requetePourAdmin($statut), $request->query->getInt('page', 1), 20, jointureCollection: true),
            'statut' => $statut,
            'statuts' => StatutPaiement::cases(),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_paiement_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function voir(Paiement $paiement): Response
    {
        return $this->render('admin/paiement/voir.html.twig', ['paiement' => $paiement]);
    }
}
