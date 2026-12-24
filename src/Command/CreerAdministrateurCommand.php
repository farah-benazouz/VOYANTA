<?php

namespace App\Command;

use App\Entity\Administrateur;
use App\Service\CompteService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Crée un compte administrateur. L'inscription publique ne crée que des voyageurs.
 * Le mot de passe est demandé en saisie masquée et n'est jamais passé en argument
 * (il apparaîtrait sinon dans l'historique du terminal).
 */
#[AsCommand(name: 'app:create-admin', description: 'Crée un compte administrateur')]
final class CreerAdministrateurCommand extends Command
{
    public function __construct(
        private readonly CompteService $comptes,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Création d\'un administrateur Voyanta');

        if (!$input->isInteractive()) {
            $io->error('Cette commande doit être lancée en mode interactif pour saisir le mot de passe.');

            return Command::FAILURE;
        }

        $administrateur = (new Administrateur())
            ->setPrenom((string) $io->ask('Prénom'))
            ->setNom((string) $io->ask('Nom'))
            ->setEmail((string) $io->ask('Adresse e-mail'))
            ->setPoste((string) $io->ask('Poste', 'Administrateur'))
            // Valeur provisoire pour la validation ; remplacée par le hachage dans CompteService.
            ->setMotDePasse('provisoire');

        $erreurs = $this->validator->validate($administrateur);
        if (\count($erreurs) > 0) {
            foreach ($erreurs as $erreur) {
                $io->error(sprintf('%s : %s', $erreur->getPropertyPath(), $erreur->getMessage()));
            }

            return Command::FAILURE;
        }

        $motDePasse = $this->demanderMotDePasse($io, 'Mot de passe (8 caractères minimum)');
        $erreursMotDePasse = $this->validator->validate($motDePasse, [
            new Assert\NotBlank(message: 'Le mot de passe est obligatoire.'),
            new Assert\Length(min: 8, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.'),
        ]);
        if (\count($erreursMotDePasse) > 0) {
            $io->error((string) $erreursMotDePasse->get(0)->getMessage());

            return Command::FAILURE;
        }

        if ($this->demanderMotDePasse($io, 'Confirmation du mot de passe') !== $motDePasse) {
            $io->error('Les deux mots de passe ne correspondent pas.');

            return Command::FAILURE;
        }

        $this->comptes->creerAdministrateur($administrateur, $motDePasse);
        $io->success(sprintf('Administrateur %s créé. Il peut se connecter sur /connexion.', $administrateur->getEmail()));

        return Command::SUCCESS;
    }

    private function demanderMotDePasse(SymfonyStyle $io, string $libelle): string
    {
        $question = (new Question($libelle))
            ->setHidden(true)
            // Refuse l'affichage en clair si le terminal ne sait pas masquer la saisie.
            ->setHiddenFallback(false);

        return (string) $io->askQuestion($question);
    }
}
