<?php

namespace App\Controller\Voyageur;

use App\Entity\Reservation;
use App\Entity\Voyageur;
use App\Enum\ModePaiement;
use App\Exception\ActionImpossibleException;
use App\Repository\ReservationRepository;
use App\Security\Voter\ReservationVoter;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Réservations du voyageur connecté (RG10 : uniquement les siennes, contrôlé par ReservationVoter).
 */
#[IsGranted('ROLE_VOYAGEUR')]
#[Route('/voyageur/reservations')]
final class ReservationController extends AbstractController
{
    #[Route('', name: 'app_reservation_index', methods: ['GET'])]
    public function index(ReservationRepository $reservations, ReservationService $service): Response
    {
        /** @var Voyageur $voyageur */
        $voyageur = $this->getUser();
        $liste = $reservations->findPourVoyageur($voyageur);

        return $this->render('voyageur/reservation/index.html.twig', [
            'reservations' => $liste,
            'annulables' => $this->annulables($liste, $service),
            'modes' => ModePaiement::cases(),
        ]);
    }

    #[Route('/{id}', name: 'app_reservation_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(ReservationVoter::VOIR, 'reservation')]
    public function voir(Reservation $reservation, ReservationService $service): Response
    {
        return $this->render('voyageur/reservation/voir.html.twig', [
            'reservation' => $reservation,
            'motif_refus_annulation' => $service->motifRefusAnnulation($reservation),
            'date_limite_annulation' => $service->dateLimiteAnnulation($reservation),
            'modes' => ModePaiement::cases(),
        ]);
    }

    #[Route('/{id}/annuler', name: 'app_reservation_annuler', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(ReservationVoter::ANNULER, 'reservation')]
    public function annuler(Request $request, Reservation $reservation, ReservationService $service): Response
    {
        if (!$this->isCsrfTokenValid('annuler-reservation-'.$reservation->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Le jeton de sécurité est invalide. Veuillez réessayer.');

            return $this->redirectToRoute('app_reservation_show', ['id' => $reservation->getId()]);
        }

        try {
            $resultat = $service->annuler($reservation);
            $this->addFlash('success', $resultat->placesRendues > 0
                ? 'Réservation annulée. Le montant remboursé est indiqué ci-dessous.'
                : 'Réservation annulée.');
        } catch (ActionImpossibleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_reservation_show', ['id' => $reservation->getId()]);
    }

    /**
     * @param list<Reservation> $reservations
     *
     * @return array<int, bool> id de réservation => annulable par le voyageur
     */
    private function annulables(array $reservations, ReservationService $service): array
    {
        $annulables = [];
        foreach ($reservations as $reservation) {
            $annulables[$reservation->getId()] = $service->peutAnnuler($reservation);
        }

        return $annulables;
    }
}
