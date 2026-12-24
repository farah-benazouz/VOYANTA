<?php

namespace App\Controller\Admin;

use App\Entity\OffreVoyage;
use App\Enum\StatutOffre;
use App\Exception\ActionImpossibleException;
use App\Form\Admin\OffreVoyageType;
use App\Pagination\Pagination;
use App\Repository\DestinationRepository;
use App\Repository\OffreVoyageRepository;
use App\Service\OffreService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * RG09 : seul l'administrateur gère les offres.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/offres')]
final class OffreController extends AbstractController
{
    #[Route('', name: 'app_admin_offre_index', methods: ['GET'])]
    public function index(Request $request, OffreVoyageRepository $offres, DestinationRepository $destinations): Response
    {
        $statut = StatutOffre::tryFrom($request->query->getString('statut'));
        $destinationId = $request->query->getInt('destination') ?: null;

        return $this->render('admin/offre/index.html.twig', [
            'pagination' => Pagination::depuis($offres->requetePourAdmin($statut, $destinationId), $request->query->getInt('page', 1)),
            'statut' => $statut,
            'destination_id' => $destinationId,
            'statuts' => StatutOffre::cases(),
            'destinations' => $destinations->findToutesParNom(),
        ]);
    }

    #[Route('/nouvelle', name: 'app_admin_offre_new', methods: ['GET', 'POST'])]
    public function nouvelle(Request $request, OffreService $service): Response
    {
        $offre = new OffreVoyage();
        $form = $this->createForm(OffreVoyageType::class, $offre);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $service->enregistrer($offre, $form->get('nouvelleImage')->getData());
            $this->addFlash('success', sprintf('L\'offre « %s » a été créée en brouillon.', $offre->getTitre()));

            return $this->redirectToRoute('app_admin_offre_show', ['id' => $offre->getId()]);
        }

        return $this->render('admin/offre/nouvelle.html.twig', ['form' => $form]);
    }

    #[Route('/{id}', name: 'app_admin_offre_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function voir(OffreVoyage $offre): Response
    {
        return $this->render('admin/offre/voir.html.twig', ['offre' => $offre]);
    }

    #[Route('/{id}/modifier', name: 'app_admin_offre_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function modifier(Request $request, OffreVoyage $offre, OffreService $service): Response
    {
        $form = $this->createForm(OffreVoyageType::class, $offre, [
            'image_existante' => $offre->getImage() !== null,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $service->enregistrer(
                $offre,
                $form->get('nouvelleImage')->getData(),
                $form->has('retirerImage') && $form->get('retirerImage')->getData() === true,
            );
            $this->addFlash('success', sprintf('L\'offre « %s » a été modifiée.', $offre->getTitre()));

            return $this->redirectToRoute('app_admin_offre_show', ['id' => $offre->getId()]);
        }

        return $this->render('admin/offre/modifier.html.twig', [
            'form' => $form,
            'offre' => $offre,
        ]);
    }

    #[Route('/{id}/publier', name: 'app_admin_offre_publish', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function publier(Request $request, OffreVoyage $offre, OffreService $service): Response
    {
        return $this->executerAction($request, $offre, 'publier', static fn () => $service->publier($offre), 'L\'offre « %s » est publiée.');
    }

    #[Route('/{id}/archiver', name: 'app_admin_offre_archive', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function archiver(Request $request, OffreVoyage $offre, OffreService $service): Response
    {
        return $this->executerAction($request, $offre, 'archiver', static fn () => $service->archiver($offre), 'L\'offre « %s » est archivée.');
    }

    #[Route('/{id}/supprimer', name: 'app_admin_offre_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function supprimer(Request $request, OffreVoyage $offre, OffreService $service): Response
    {
        if (!$this->jetonValide($request, 'supprimer', $offre)) {
            return $this->redirectToRoute('app_admin_offre_show', ['id' => $offre->getId()]);
        }

        try {
            $titre = $offre->getTitre();
            $service->supprimer($offre);
            $this->addFlash('success', sprintf('L\'offre « %s » a été supprimée.', $titre));
        } catch (ActionImpossibleException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_admin_offre_show', ['id' => $offre->getId()]);
        }

        return $this->redirectToRoute('app_admin_offre_index');
    }

    private function executerAction(Request $request, OffreVoyage $offre, string $action, callable $traitement, string $messageSucces): Response
    {
        if ($this->jetonValide($request, $action, $offre)) {
            try {
                $traitement();
                $this->addFlash('success', sprintf($messageSucces, $offre->getTitre()));
            } catch (ActionImpossibleException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_admin_offre_show', ['id' => $offre->getId()]);
    }

    private function jetonValide(Request $request, string $action, OffreVoyage $offre): bool
    {
        if ($this->isCsrfTokenValid($action.'-offre-'.$offre->getId(), $request->getPayload()->getString('_token'))) {
            return true;
        }

        $this->addFlash('danger', 'Le jeton de sécurité est invalide. Veuillez réessayer.');

        return false;
    }
}
