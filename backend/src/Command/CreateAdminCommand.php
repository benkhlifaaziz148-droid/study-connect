<?php

namespace App\Command;

use App\Entity\Etudiant;
use App\Enum\Annee;
use App\Enum\Filiere;
use App\Repository\EtudiantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Creates an administrator account, or gives the administrator role to an existing account.
 *
 *   docker compose exec -u www-data php php bin/console app:admin:create admin@exemple.tn
 *
 * The password is asked interactively (hidden) and stored hashed. It is never written to a file:
 * --password exists for scripts, but then it may stay in the shell history.
 */
#[AsCommand(name: 'app:admin:create', description: 'Crée un compte administrateur (ou donne le rôle à un compte existant)')]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly EtudiantRepository $etudiants,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email de connexion')
            ->addOption('password', null, InputOption::VALUE_REQUIRED, 'Mot de passe (sinon demandé sans affichage)')
            ->addOption('prenom', null, InputOption::VALUE_REQUIRED, 'Prénom affiché', 'Administrateur')
            ->addOption('nom', null, InputOption::VALUE_REQUIRED, 'Nom affiché', 'StudyConnect');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $io->error('Email invalide.');

            return Command::INVALID;
        }

        $existing = $this->etudiants->findOneBy(['email' => $email]);
        $password = $input->getOption('password');
        if ($password === null && ($existing === null || $input->isInteractive())) {
            $password = $io->askHidden($existing ? 'Nouveau mot de passe (Entrée = inchangé)' : 'Mot de passe', function (?string $value) use ($existing) {
                if (($value === null || $value === '') && $existing !== null) {
                    return null;
                }

                return $value;
            });
        }
        if ($password === null && $existing === null) {
            $io->error('Un mot de passe est obligatoire pour créer le compte.');

            return Command::INVALID;
        }
        if ($password !== null && ($problem = self::passwordProblem($password)) !== null) {
            $io->error($problem);

            return Command::INVALID;
        }

        $admin = $existing ?? (new Etudiant())
            ->setEmail($email)
            ->setPrenom((string) $input->getOption('prenom'))
            ->setNom((string) $input->getOption('nom'))
            ->setFiliere(Filiere::MPDAM)
            ->setAnnee(Annee::M2)
            ->setPhoto('/images/default-avatar.svg')
            ->setBiographie('Compte d’administration de StudyConnect.');
        if ($password !== null) {
            $admin->setMotDePasse($this->hasher->hashPassword($admin, $password));
        }
        $admin->setAdmin(true)->reactiver();

        $this->em->persist($admin);
        $this->em->flush();

        $io->success(\sprintf('%s est administrateur%s.', $email, $existing ? ' (compte existant)' : ' (compte créé)'));

        return Command::SUCCESS;
    }

    /** Same rule as the registration form: 12+ characters with an uppercase, a digit and a symbol. */
    public static function passwordProblem(string $password): ?string
    {
        return match (true) {
            mb_strlen($password) < 12 => 'Le mot de passe doit contenir au moins 12 caractères.',
            !preg_match('/[A-Z]/', $password), !preg_match('/\d/', $password), !preg_match('/[^A-Za-z0-9]/', $password) => 'Le mot de passe doit contenir une majuscule, un chiffre et un symbole.',
            default => null,
        };
    }
}
