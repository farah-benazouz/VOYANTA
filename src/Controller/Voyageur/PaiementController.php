<?php

namespace App\Controller\Voyageur;

use App\Entity\Paiement;
use App\Entity\Voyageur;
use App\Enum\ModePaiement;
use App\Exception\ActionImpossibleException;
use App\Repository\PaiementRepository;
use App\Security\Voter\PaiementVoter;
use App\Service\PaiementService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Paiements SIMULÉS du voyageur connecté : aucune donnée bancaire n'est demandée.
 */
#[IsGranted('ROLE_VOYAGEUR')]
#[Route('/voyageur/paiements')]
final class PaiementController extends AbstractController
{
    public const JETON_CREATION = 'payer-reservations';

    #[Route('', name: 'app_paiement_index', methods: ['GET'])]
    public function index(PaiementRepository $paiements): Response
    {
        /** @var Voyageur $voyageur */
        $voyageur = $this->getUser();

        return $this->render('voyageur/paiement/index.html.twig', [
            'paiements' => $paiements->findPourVoyageur($voyageur),
        ]);
    }

    /**
     * Un seul paiement pour les réservations cochées (ou pour la réservation de la page « Payer maintenant »).
     * Les identifiants reçus ne sont qu'une demande : PaiementService vérifie le propriétaire et le statut.
     */
    #[Route('', name: 'app_paiement_new', methods: ['POST'])]
    public function nouveau(Request $request, PaiementService $service): Response
    {
        $retour = $request->getPayload()->getString('retour') === 'reservation' && $request->getPayload()->all('reservations') !== []
            ? $this->generateUrl('app_reservation_show', ['id' => (int) $request->getPayload()->all('reservations')[0]])
            : $this->generateUrl('app_reservation_index');

        if (!$this->isCsrfTokenValid(self::JETON_CREATION, $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Le jeton de sécurité est invalide. Veuillez réessayer.');

            return $this->redirect($retour);
        }

        /** @var Voyageur $voyageur */
        $voyageur = $this->getUser();
        try {
            $paiement = $service->creer(
                $voyageur,
                array_map('intval', array_filter($request->getPayload()->all('reservations'), 'is_scalar')),
                ModePaiement::tryFrom($request->getPayload()->getString('mode')),
            );
        } catch (ActionImpossibleException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirect($retour);
        }

        return $this->redirectToRoute('app_paiement_show', ['id' => $paiement->getId()]);
    }

    #[Route('/{id}', name: 'app_paiement_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(PaiementVoter::VOIR, 'paiement')]
    public function voir(Paiement $paiement): Response
    {
        return $this->render('voyageur/paiement/voir.html.twig', [
            'paiement' => $paiement,
            'simulable' => PaiementService::estModifiable($paiement),
        ]);
    }

    #[Route('/{id}/simuler-succes', name: 'app_paiement_succes', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(PaiementVoter::SIMULER, 'paiement')]
    public function simulerSucces(Request $request, Paiement $paiement, PaiementService $service): Response
    {
        return $this->simuler($request, $paiement, static fn () => $service->confirmer($paiement), 'success', 'Paiement accepté : vos réservations sont confirmées.');
    }

    #[Route('/{id}/simuler-echec', name: 'app_paiement_echec', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(PaiementVoter::SIMULER, 'paiement')]
    public function simulerEchec(Request $request, Paiement $paiement, PaiementService $service): Response
    {
        return $this->simuler($request, $paiement, static fn () => $service->echouer($paiement), 'warning', 'Paiement refusé : vos réservations restent en attente. Vous pouvez réessayer.');
    }

    private function simuler(Request $request, Paiement $paiement, callable $traitement, string $type, string $message): Response
    {
        if (!$this->isCsrfTokenValid('simuler-paiement-'.$paiement->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Le jeton de sécurité est invalide. Veuillez réessayer.');
        } else {
            try {
                $traitement();
                $this->addFlash($type, $message);
            } catch (ActionImpossibleException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_paiement_show', ['id' => $paiement->getId()]);
    }
}
