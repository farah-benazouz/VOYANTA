<?php

namespace App\Service;

use App\Entity\Administrateur;
use App\Entity\Utilisateur;
use App\Entity\Voyageur;
use App\Exception\ActionImpossibleException;
use App\Repository\ReservationRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gestion des comptes par l'administrateur. Le type d'un compte (voyageur ou administrateur)
 * ne change jamais : il correspond à la classe Doctrine (héritage SINGLE_TABLE).
 */
final class UtilisateurService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Transaction $transaction,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly ReservationRepository $reservations,
        private readonly FileUploader $fileUploader,
    ) {
    }

    public function enregistrer(Utilisateur $utilisateur): void
    {
        $this->em->flush();
    }

    /**
     * Motif du refus de suppression, ou null si la suppression est permise.
     */
    public function motifRefusSuppression(Utilisateur $cible, Utilisateur $auteur): ?string
    {
        if ($cible->getId() === $auteur->getId()) {
            return 'Vous ne pouvez pas supprimer votre propre compte.';
        }

        if ($cible instanceof Administrateur && $this->utilisateurs->compterAdministrateurs() <= 1) {
            return 'Impossible de supprimer le dernier administrateur.';
        }

        if ($cible instanceof Voyageur) {
            $nombre = $this->reservations->compterPourVoyageur($cible);
            if ($nombre > 0) {
                return sprintf(
                    'Impossible de supprimer le compte de %s %s : il a %d réservation%s. Les réservations et leurs paiements doivent être conservés.',
                    $cible->getPrenom(),
                    $cible->getNom(),
                    $nombre,
                    $nombre > 1 ? 's' : '',
                );
            }
        }

        return null;
    }

    /**
     * Supprime le compte (ses favoris partent avec lui), puis sa photo une fois la suppression enregistrée.
     * Les règles sont revérifiées dans la transaction, après verrouillage du compte supprimé et de celui
     * de l'auteur (par id croissant) : deux administrateurs qui se suppriment l'un l'autre en même temps
     * sont traités l'un après l'autre, et le second est refusé s'il ne reste qu'un administrateur.
     */
    public function supprimer(Utilisateur $cible, Utilisateur $auteur): void
    {
        $photo = $cible->getPhotoProfil();

        $this->transaction->executer(function () use ($cible, $auteur): void {
            $this->transaction->verrouillerParIdCroissant([$cible, $auteur]);
            $motif = $this->motifRefusSuppression($cible, $auteur);
            if ($motif !== null) {
                throw new ActionImpossibleException($motif);
            }

            $this->em->remove($cible);
        });

        $this->fileUploader->supprimer($photo, FileUploader::PHOTOS);
    }
}
