<?php

namespace App\Controller\Voyageur;

use App\Entity\OffreVoyage;
use App\Entity\Voyageur;
use App\Repository\FavoriRepository;
use App\Repository\OffreVoyageRepository;
use App\Service\FavoriService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Favoris du voyageur connecté (RG10). Les boutons sont de simples formulaires POST :
 * ils fonctionnent sans JavaScript et ramènent à la page d'où ils ont été envoyés.
 */
#[IsGranted('ROLE_VOYAGEUR')]
#[Route('/voyageur/favoris')]
final class FavoriController extends AbstractController
{
    #[Route('', name: 'app_favori_index', methods: ['GET'])]
    public function index(FavoriRepository $favoris): Response
    {
        /** @var Voyageur $voyageur */
        $voyageur = $this->getUser();

        return $this->render('voyageur/favori/index.html.twig', [
            'favoris' => $favoris->findPourVoyageur($voyageur),
        ]);
    }

    /**
     * GET : un visiteur qui clique sur le cœur est envoyé à la connexion par le pare-feu,
     * puis ramené ici et redirigé vers l'offre. POST : ajout.
     * Seule une offre visible du public peut être ajoutée.
     */
    #[Route('/{id}/ajouter', name: 'app_favori_ajouter', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function ajouter(int $id, Request $request, OffreVoyageRepository $offres, FavoriService $service): Response
    {
        $offre = $offres->findVisible($id) ?? throw $this->createNotFoundException('Cette offre n\'existe pas ou n\'est plus proposée.');
        if (!$request->isMethod('POST')) {
            return $this->redirectToRoute('app_offre_show', ['id' => $offre->getId()]);
        }

        if ($this->jetonValide($request, $offre)) {
            /** @var Voyageur $voyageur */
            $voyageur = $this->getUser();
            $service->ajouter($voyageur, $offre);
            $this->addFlash('success', sprintf('« %s » est dans vos favoris.', $offre->getTitre()));
        }

        return $this->redirect($this->urlRetour($request, $offre));
    }

    /**
     * Le retrait reste possible quand l'offre n'est plus réservable.
     */
    #[Route('/{id}/retirer', name: 'app_favori_retirer', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function retirer(OffreVoyage $offre, Request $request, FavoriService $service): Response
    {
        if ($this->jetonValide($request, $offre)) {
            /** @var Voyageur $voyageur */
            $voyageur = $this->getUser();
            $service->retirer($voyageur, $offre);
            $this->addFlash('success', sprintf('« %s » a été retirée de vos favoris.', $offre->getTitre()));
        }

        return $this->redirect($this->urlRetour($request, $offre));
    }

    private function jetonValide(Request $request, OffreVoyage $offre): bool
    {
        if ($this->isCsrfTokenValid('favori-'.$offre->getId(), $request->getPayload()->getString('_token'))) {
            return true;
        }

        $this->addFlash('danger', 'Le jeton de sécurité est invalide. Veuillez réessayer.');

        return false;
    }

    /**
     * Page d'origine, limitée à un chemin interne au site (pas de redirection vers un autre domaine).
     */
    private function urlRetour(Request $request, OffreVoyage $offre): string
    {
        $retour = $request->getPayload()->getString('retour');
        if (str_starts_with($retour, '/') && !str_starts_with($retour, '//') && !str_contains($retour, '\\')) {
            return $retour;
        }

        return $this->generateUrl('app_favori_index');
    }
}
