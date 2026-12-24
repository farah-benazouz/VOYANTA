<?php

namespace App\Controller\Voyageur;

use App\Entity\Avis;
use App\Entity\Reservation;
use App\Exception\ActionImpossibleException;
use App\Form\AvisType;
use App\Security\Voter\AvisVoter;
use App\Service\AvisService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Avis du voyageur sur ses voyages terminés (RG11, contrôlé par AvisVoter).
 */
#[IsGranted('ROLE_VOYAGEUR')]
final class AvisController extends AbstractController
{
    #[Route('/voyageur/reservations/{id}/avis', name: 'app_avis_new', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted(AvisVoter::DONNER, 'reservation', message: 'Cette réservation ne peut pas recevoir d\'avis.')]
    public function nouveau(Request $request, Reservation $reservation, AvisService $service): Response
    {
        // Réservation rattachée avant la validation (contrainte NotNull de l'entité).
        $avis = (new Avis())->setReservation($reservation);
        $form = $this->createForm(AvisType::class, $avis);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $service->creer($reservation, $avis);
                $this->addFlash('success', 'Merci pour votre avis. Il sera publié après validation.');
            } catch (ActionImpossibleException $e) {
                $this->addFlash('danger', $e->getMessage());
            }

            return $this->redirectToRoute('app_reservation_show', ['id' => $reservation->getId()]);
        }

        return $this->render('voyageur/avis/formulaire.html.twig', [
            'form' => $form,
            'reservation' => $reservation,
            'avis' => null,
        ]);
    }

    #[Route('/voyageur/avis/{id}/modifier', name: 'app_avis_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted(AvisVoter::MODIFIER, 'avis')]
    public function modifier(Request $request, Avis $avis, AvisService $service): Response
    {
        $form = $this->createForm(AvisType::class, $avis);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $service->modifier($avis);
            $this->addFlash('success', 'Votre avis est modifié. Il sera de nouveau publié après validation.');

            return $this->redirectToRoute('app_reservation_show', ['id' => $avis->getReservation()->getId()]);
        }

        return $this->render('voyageur/avis/formulaire.html.twig', [
            'form' => $form,
            'reservation' => $avis->getReservation(),
            'avis' => $avis,
        ]);
    }
}
