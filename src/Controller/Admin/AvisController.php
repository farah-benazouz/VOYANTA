<?php

namespace App\Controller\Admin;

use App\Entity\Avis;
use App\Exception\ActionImpossibleException;
use App\Pagination\Pagination;
use App\Repository\AvisRepository;
use App\Service\AvisService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Modération des avis : approbation et suppression. La note des destinations est recalculée par AvisService.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/avis')]
final class AvisController extends AbstractController
{
    private const FILTRES = ['attente' => false, 'approuves' => true];

    #[Route('', name: 'app_admin_avis_index', methods: ['GET'])]
    public function index(Request $request, AvisRepository $avis): Response
    {
        $filtre = $request->query->getString('statut');
        $approuve = self::FILTRES[$filtre] ?? null;

        return $this->render('admin/avis/index.html.twig', [
            'pagination' => Pagination::depuis($avis->requetePourAdmin($approuve), $request->query->getInt('page', 1), 20),
            'filtre' => $approuve === null ? '' : $filtre,
        ]);
    }

    #[Route('/{id}/approuver', name: 'app_admin_avis_approuver', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function approuver(Request $request, Avis $avis, AvisService $service): Response
    {
        if ($this->jetonValide($request, 'approuver', $avis)) {
            try {
                $service->approuver($avis);
                $this->addFlash('success', 'Avis approuvé : il est maintenant visible sur le site.');
            } catch (ActionImpossibleException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->retour($request);
    }

    #[Route('/{id}/supprimer', name: 'app_admin_avis_supprimer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function supprimer(Request $request, Avis $avis, AvisService $service): Response
    {
        if ($this->jetonValide($request, 'supprimer', $avis)) {
            $service->supprimer($avis);
            $this->addFlash('success', 'Avis supprimé.');
        }

        return $this->retour($request);
    }

    private function jetonValide(Request $request, string $action, Avis $avis): bool
    {
        if ($this->isCsrfTokenValid($action.'-avis-'.$avis->getId(), $request->getPayload()->getString('_token'))) {
            return true;
        }
        $this->addFlash('danger', 'Le jeton de sécurité est invalide. Veuillez réessayer.');

        return false;
    }

    private function retour(Request $request): Response
    {
        $filtre = $request->query->getString('statut');

        return $this->redirectToRoute('app_admin_avis_index', isset(self::FILTRES[$filtre]) ? ['statut' => $filtre] : []);
    }
}
