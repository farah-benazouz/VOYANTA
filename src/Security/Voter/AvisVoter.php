<?php

namespace App\Security\Voter;

use App\Entity\Avis;
use App\Entity\Reservation;
use App\Entity\Voyageur;
use App\Enum\StatutReservation;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * RG11 : un avis porte sur une réservation admissible, un seul par réservation.
 *
 * - AVIS_DONNER (sujet : Reservation) : la réservation appartient au voyageur connecté, elle est
 *   CONFIRMEE, sa date de retour est passée et elle n'a pas encore d'avis.
 * - AVIS_MODIFIER (sujet : Avis) : l'avis porte sur une réservation du voyageur connecté.
 *
 * L'administrateur modère les avis (approbation, suppression) mais n'en rédige pas.
 *
 * @extends Voter<string, Reservation|Avis>
 */
final class AvisVoter extends Voter
{
    public const DONNER = 'AVIS_DONNER';
    public const MODIFIER = 'AVIS_MODIFIER';

    public function __construct(private readonly ClockInterface $horloge)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return ($attribute === self::DONNER && $subject instanceof Reservation)
            || ($attribute === self::MODIFIER && $subject instanceof Avis);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $voyageur = $token->getUser();
        if (!$voyageur instanceof Voyageur) {
            return false;
        }

        return $subject instanceof Reservation
            ? $this->peutDonner($subject, $voyageur, $vote)
            : $subject->getVoyageur()?->getId() === $voyageur->getId();
    }

    private function peutDonner(Reservation $reservation, Voyageur $voyageur, ?Vote $vote): bool
    {
        $aujourdhui = $this->horloge->now()->setTime(0, 0);
        $retour = $reservation->getOffreVoyage()?->getDateRetour()?->setTime(0, 0);

        $motif = match (true) {
            $reservation->getVoyageur()?->getId() !== $voyageur->getId() => 'Cette réservation ne vous appartient pas.',
            $reservation->getStatut() !== StatutReservation::CONFIRMEE => 'Seule une réservation confirmée peut recevoir un avis.',
            $retour === null || $retour >= $aujourdhui => 'Vous pourrez donner votre avis après la date de retour du voyage.',
            $reservation->getAvis() !== null => 'Vous avez déjà donné un avis sur cette réservation.',
            default => null,
        };

        if ($motif !== null) {
            $vote?->addReason($motif);
        }

        return $motif === null;
    }
}
