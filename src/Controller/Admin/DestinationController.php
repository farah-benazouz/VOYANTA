<?php

namespace App\Controller\Admin;

use App\Entity\Destination;
use App\Exception\ActionImpossibleException;
use App\Form\Admin\DestinationType;
use App\Pagination\Pagination;
use App\Repository\DestinationRepository;
use App\Service\DestinationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * RG09 : seul l'administrateur gère les destinations.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/destinations')]
final class DestinationController extends AbstractController
{
    #[Route('', name: 'app_admin_destination_index', methods: ['GET'])]
    public function index(Request $request, DestinationRepository $destinations): Response
    {
        $recherche = mb_substr(trim($request->query->getString('q')), 0, 100);

        return $this->render('admin/destination/index.html.twig', [
            'pagination' => Pagination::depuis($destinations->requetePourAdmin($recherche), $request->query->getInt('page', 1)),
            'recherche' => $recherche,
        ]);
    }

    #[Route('/nouvelle', name: 'app_admin_destination_new', methods: ['GET', 'POST'])]
    public function nouvelle(Request $request, DestinationService $service): Response
    {
        $destination = new Destination();
        $form = $this->createForm(DestinationType::class, $destination);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $service->enregistrer($destination, $form->get('nouvellesImages')->getData() ?? []);
            $this->addFlash('success', sprintf('La destination « %s » a été créée.', $destination->getNom()));

            return $this->redirectToRoute('app_admin_destination_show', ['id' => $destination->getId()]);
        }

        return $this->render('admin/destination/nouvelle.html.twig', ['form' => $form]);
    }

    #[Route('/{id}', name: 'app_admin_destination_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function voir(Destination $destination): Response
    {
        return $this->render('admin/destination/voir.html.twig', ['destination' => $destination]);
    }

    #[Route('/{id}/modifier', name: 'app_admin_destination_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function modifier(Request $request, Destination $destination, DestinationService $service): Response
    {
        $form = $this->createForm(DestinationType::class, $destination, [
            'images_existantes' => $destination->getImages(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $service->enregistrer(
                $destination,
                $form->get('nouvellesImages')->getData() ?? [],
                $this->imagesARetirer($form),
            );
            $this->addFlash('success', sprintf('La destination « %s » a été modifiée.', $destination->getNom()));

            return $this->redirectToRoute('app_admin_destination_show', ['id' => $destination->getId()]);
        }

        return $this->render('admin/destination/modifier.html.twig', [
            'form' => $form,
            'destination' => $destination,
        ]);
    }

    #[Route('/{id}/supprimer', name: 'app_admin_destination_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function supprimer(Request $request, Destination $destination, DestinationService $service): Response
    {
        if (!$this->isCsrfTokenValid('supprimer-destination-'.$destination->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Le jeton de sécurité est invalide. Veuillez réessayer.');

            return $this->redirectToRoute('app_admin_destination_show', ['id' => $destination->getId()]);
        }

        try {
            $nom = $destination->getNom();
            $service->supprimer($destination);
            $this->addFlash('success', sprintf('La destination « %s » a été supprimée.', $nom));
        } catch (ActionImpossibleException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_admin_destination_show', ['id' => $destination->getId()]);
        }

        return $this->redirectToRoute('app_admin_destination_index');
    }

    /**
     * @return list<string>
     */
    private function imagesARetirer(FormInterface $form): array
    {
        return $form->has('imagesARetirer') ? array_values($form->get('imagesARetirer')->getData() ?? []) : [];
    }
}
