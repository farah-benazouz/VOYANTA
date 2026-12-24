<?php

namespace App\Controller;

use App\Entity\OffreVoyage;
use App\Entity\Voyageur;
use App\Exception\ActionImpossibleException;
use App\Form\RechercheOffresType;
use App\Form\ReservationType;
use App\Pagination\Pagination;
use App\Recherche\CriteresRechercheOffres;
use App\Repository\AvisRepository;
use App\Repository\DestinationRepository;
use App\Repository\OffreVoyageRepository;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Catalogue public des offres, accessible sans connexion.
 * Seules les offres visibles (RG12) sont listées ou consultables : les autres renvoient une 404.
 */
#[Route('/offres')]
final class OffreController extends AbstractController
{
    private const PAR_PAGE = 12;

    #[Route('', name: 'app_offre_index', methods: ['GET'])]
    public function index(Request $request, OffreVoyageRepository $offres, DestinationRepository $destinations): Response
    {
        $criteres = new CriteresRechercheOffres();
        $form = $this->createForm(RechercheOffresType::class, $criteres, ['pays' => $destinations->findPays()]);
        $form->handleRequest($request);

        // Filtres invalides : les erreurs sont affichées et le catalogue n'est pas filtré.
        $filtresValides = !$form->isSubmitted() || $form->isValid();
        $criteresAppliques = $filtresValides ? $criteres : new CriteresRechercheOffres();

        return $this->render('offre/index.html.twig', [
            // Vue du formulaire (et non le formulaire) : une recherche invalide reste une page 200, pas une 422.
            'form' => $form->createView(),
            'filtres_valides' => $filtresValides,
            'criteres' => $criteresAppliques,
            'pagination' => Pagination::depuis($offres->requeteCatalogue($criteresAppliques), $request->query->getInt('page', 1), self::PAR_PAGE),
            // Paramètres de recherche conservés dans les liens de pagination.
            'parametres' => array_filter(
                array_diff_key($request->query->all(), ['page' => true]),
                static fn (mixed $valeur): bool => \is_string($valeur) && $valeur !== '',
            ),
        ]);
    }

    #[Route('/{id}', name: 'app_offre_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function voir(int $id, OffreVoyageRepository $offres, AvisRepository $avis): Response
    {
        $offre = $this->offreVisible($id, $offres);

        return $this->rendreFiche($offre, $avis, $this->isGranted('ROLE_VOYAGEUR') ? $this->formulaireReservation($offre) : null);
    }

    /**
     * Bouton Réserver (RG02).
     * GET : un visiteur est envoyé à la connexion par le pare-feu, qui mémorise cette adresse ;
     * après connexion, il revient ici puis sur la fiche de l'offre.
     * POST : création de la réservation EN_ATTENTE par ReservationService.
     */
    #[Route('/{id}/reserver', name: 'app_offre_reserver', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_VOYAGEUR', message: 'Seul un compte voyageur peut réserver.')]
    public function reserver(int $id, Request $request, OffreVoyageRepository $offres, AvisRepository $avis, ReservationService $service): Response
    {
        $offre = $this->offreVisible($id, $offres);
        if (!$request->isMethod('POST')) {
            return $this->redirectToRoute('app_offre_show', ['id' => $offre->getId()]);
        }

        $form = $this->formulaireReservation($offre);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->rendreFiche($offre, $avis, $form);
        }

        /** @var Voyageur $voyageur */
        $voyageur = $this->getUser();
        try {
            $reservation = $service->reserver($offre, $voyageur, (int) $form->get('nombreVoyageurs')->getData());
        } catch (ActionImpossibleException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_offre_show', ['id' => $offre->getId()]);
        }

        $this->addFlash('success', 'Votre réservation est enregistrée. Payez-la maintenant ou continuez vos réservations.');

        return $this->redirectToRoute('app_reservation_show', ['id' => $reservation->getId()]);
    }

    private function formulaireReservation(OffreVoyage $offre): FormInterface
    {
        return $this->createForm(ReservationType::class, null, [
            'action' => $this->generateUrl('app_offre_reserver', ['id' => $offre->getId()]),
            'places' => (int) $offre->getPlacesDisponibles(),
            'voyageurs_defaut' => $offre->getNombreVoyageursParDefaut(),
        ]);
    }

    private function rendreFiche(OffreVoyage $offre, AvisRepository $avis, ?FormInterface $form): Response
    {
        return $this->render('offre/voir.html.twig', [
            'offre' => $offre,
            'avis' => $avis->findApprouvesPourDestination($offre->getDestination()),
            'form_reservation' => $form,
        ]);
    }

    private function offreVisible(int $id, OffreVoyageRepository $offres): OffreVoyage
    {
        return $offres->findVisible($id) ?? throw $this->createNotFoundException('Cette offre n\'existe pas ou n\'est plus proposée.');
    }
}
