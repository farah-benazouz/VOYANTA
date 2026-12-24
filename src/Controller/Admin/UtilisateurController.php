<?php

namespace App\Controller\Admin;

use App\Entity\Utilisateur;
use App\Entity\Voyageur;
use App\Exception\ActionImpossibleException;
use App\Form\Admin\UtilisateurType;
use App\Pagination\Pagination;
use App\Repository\ReservationRepository;
use App\Repository\UtilisateurRepository;
use App\Service\UtilisateurService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Comptes utilisateurs : liste, détail, modification, suppression. Pas de création ici :
 * les voyageurs s'inscrivent eux-mêmes, les administrateurs sont créés par la commande app:create-admin.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/utilisateurs')]
final class UtilisateurController extends AbstractController
{
    private const TYPES = ['voyageur' => 'Voyageurs', 'administrateur' => 'Administrateurs'];

    #[Route('', name: 'app_admin_utilisateur_index', methods: ['GET'])]
    public function index(Request $request, UtilisateurRepository $utilisateurs): Response
    {
        $type = $request->query->getString('type');
        $type = isset(self::TYPES[$type]) ? $type : null;
        $recherche = mb_substr(trim($request->query->getString('q')), 0, 100);

        return $this->render('admin/utilisateur/index.html.twig', [
            'pagination' => Pagination::depuis($utilisateurs->requetePourAdmin($type, $recherche), $request->query->getInt('page', 1), 20),
            'type' => $type,
            'types' => self::TYPES,
            'recherche' => $recherche,
        ]);
    }

    #[Route('/{id}', name: 'app_admin_utilisateur_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function voir(Utilisateur $utilisateur, UtilisateurService $service, ReservationRepository $reservations): Response
    {
        /** @var Utilisateur $auteur */
        $auteur = $this->getUser();

        return $this->render('admin/utilisateur/voir.html.twig', [
            'utilisateur' => $utilisateur,
            'nombre_reservations' => $utilisateur instanceof Voyageur ? $reservations->compterPourVoyageur($utilisateur) : null,
            'motif_refus_suppression' => $service->motifRefusSuppression($utilisateur, $auteur),
        ]);
    }

    #[Route('/{id}/modifier', name: 'app_admin_utilisateur_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function modifier(Request $request, Utilisateur $utilisateur, UtilisateurService $service): Response
    {
        $form = $this->createForm(UtilisateurType::class, $utilisateur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $service->enregistrer($utilisateur);
            $this->addFlash('success', sprintf('Le compte de %s %s a été modifié.', $utilisateur->getPrenom(), $utilisateur->getNom()));

            return $this->redirectToRoute('app_admin_utilisateur_show', ['id' => $utilisateur->getId()]);
        }

        return $this->render('admin/utilisateur/modifier.html.twig', [
            'form' => $form,
            'utilisateur' => $utilisateur,
        ]);
    }

    #[Route('/{id}/supprimer', name: 'app_admin_utilisateur_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function supprimer(Request $request, Utilisateur $utilisateur, UtilisateurService $service): Response
    {
        if (!$this->isCsrfTokenValid('supprimer-utilisateur-'.$utilisateur->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Le jeton de sécurité est invalide. Veuillez réessayer.');

            return $this->redirectToRoute('app_admin_utilisateur_show', ['id' => $utilisateur->getId()]);
        }

        /** @var Utilisateur $auteur */
        $auteur = $this->getUser();
        $nom = $utilisateur->getPrenom().' '.$utilisateur->getNom();
        try {
            $service->supprimer($utilisateur, $auteur);
        } catch (ActionImpossibleException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_admin_utilisateur_show', ['id' => $utilisateur->getId()]);
        }

        $this->addFlash('success', sprintf('Le compte de %s a été supprimé.', $nom));

        return $this->redirectToRoute('app_admin_utilisateur_index');
    }
}
