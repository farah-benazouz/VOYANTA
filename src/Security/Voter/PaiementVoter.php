<?php

namespace App\Security\Voter;

use App\Entity\Administrateur;
use App\Entity\Paiement;
use App\Entity\Voyageur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * RG10 : un voyageur ne voit et ne règle que ses propres paiements.
 * L'administrateur consulte les paiements sans pouvoir simuler de règlement.
 *
 * @extends Voter<string, Paiement>
 */
final class PaiementVoter extends Voter
{
    public const VOIR = 'PAIEMENT_VOIR';
    public const SIMULER = 'PAIEMENT_SIMULER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VOIR, self::SIMULER], true) && $subject instanceof Paiement;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();

        if ($utilisateur instanceof Administrateur) {
            return $attribute === self::VOIR;
        }

        return $utilisateur instanceof Voyageur
            && $subject->getVoyageur()?->getId() === $utilisateur->getId();
    }
}
