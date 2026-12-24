<?php

namespace App\Security\Voter;

use App\Entity\Administrateur;
use App\Entity\Reservation;
use App\Entity\Voyageur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * RG10 : un voyageur ne voit et n'annule que ses propres réservations.
 * L'administrateur peut les consulter et les annuler, mais jamais les payer à la place du voyageur.
 * Les règles métier (statut, délai) restent dans ReservationService.
 *
 * @extends Voter<string, Reservation>
 */
final class ReservationVoter extends Voter
{
    public const VOIR = 'RESERVATION_VOIR';
    public const ANNULER = 'RESERVATION_ANNULER';
    public const PAYER = 'RESERVATION_PAYER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VOIR, self::ANNULER, self::PAYER], true) && $subject instanceof Reservation;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();

        if ($utilisateur instanceof Administrateur) {
            return $attribute !== self::PAYER;
        }

        return $utilisateur instanceof Voyageur
            && $subject->getVoyageur()?->getId() === $utilisateur->getId();
    }
}
