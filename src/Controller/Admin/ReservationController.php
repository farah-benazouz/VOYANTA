<?php

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Enum\StatutReservation;
use App\Exception\ActionImpossibleException;
use App\Pagination\Pagination;
use App\Repository\ReservationRepository;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Réservations côté administration. L'annulation passe par le même ReservationService que le voyageur :
 * pas de délai pour l'administrateur, mais une réservation confirmée ne s'annule plus une fois le voyage commencé.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/reservations')]
final class ReservationController extends AbstractController
{
    #[Route('', name: 'app_admin_reservation_index', methods: ['GET'])]
    public function index(Request $request, ReservationRepository $reservations): Response
    {
        $statut = StatutReservation::tryFrom($request->query->getString('statut'));
        $recherche = mb_substr(trim($request->query->getString('q')), 0, 100);

        return $this->render('admin/reservation/index.html.twig', [
            'pagination' => Pagination::depuis($reservations->requetePourAdmin($statut, $recherche), $request->query->getInt('page', 1), 20),
            'statut' => $statut,
            'recherche' => $recherche,
            'statuts' => StatutReservation::cases(),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_reservation_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function voir(Reservation $reservation, ReservationService $service): Response
    {
        return $this->render('admin/reservation/voir.html.twig', [
            'reservation' => $reservation,
            'motif_refus_annulation' => $service->motifRefusAnnulation($reservation, parAdministrateur: true),
        ]);
    }

    /**
     * GET : page de confirmation (places rendues, montant remboursé). POST : annulation.
     */
    #[Route('/{id}/annuler', name: 'app_admin_reservation_annuler', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function annuler(Request $request, Reservation $reservation, ReservationService $service): Response
    {
        $motif = $service->motifRefusAnnulation($reservation, parAdministrateur: true);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('admin-annuler-reservation-'.$reservation->getId(), $request->getPayload()->getString('_token'))) {
                $this->addFlash('danger', 'Le jeton de sécurité est invalide. Veuillez réessayer.');

                return $this->redirectToRoute('app_admin_reservation_annuler', ['id' => $reservation->getId()]);
            }

            try {
                $resultat = $service->annuler($reservation, parAdministrateur: true);
                $this->addFlash('success', sprintf(
                    'Réservation n°%d annulée. Places rendues : %d. Montant remboursé : %s.',
                    $reservation->getId(),
                    $resultat->placesRendues,
                    str_replace('.', ',', $resultat->montantRembourse),
                ));
            } catch (ActionImpossibleException $e) {
                $this->addFlash('danger', $e->getMessage());
            }

            return $this->redirectToRoute('app_admin_reservation_show', ['id' => $reservation->getId()]);
        }

        if ($motif !== null) {
            $this->addFlash('danger', $motif);

            return $this->redirectToRoute('app_admin_reservation_show', ['id' => $reservation->getId()]);
        }

        return $this->render('admin/reservation/annuler.html.twig', [
            'reservation' => $reservation,
            'apercu' => $service->apercuAnnulation($reservation),
        ]);
    }
}
