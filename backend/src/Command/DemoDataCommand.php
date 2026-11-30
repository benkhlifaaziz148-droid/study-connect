<?php

namespace App\Command;

use App\Entity\Etudiant;
use App\Entity\Evenement;
use App\Entity\Participation;
use App\Entity\Group;
use App\Entity\Membership;
use App\Entity\Message;
use App\Entity\Ressource;
use App\Enum\Annee;
use App\Enum\Filiere;
use App\Enum\GroupRole;
use App\Enum\TypeEvenement;
use App\Enum\TypeRessource;
use App\Repository\EtudiantRepository;
use App\Repository\EvenementRepository;
use App\Repository\GroupRepository;
use App\Repository\MembershipRepository;
use App\Repository\RessourceRepository;
use App\Service\PhotoStorage;
use App\Service\RessourceFileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Demo data (accounts, groups, members, chat messages) for teammates, the defense and the deployment.
 *
 *   docker compose exec -u www-data php php bin/console app:demo-data
 *
 * Idempotent: an account (by email) or a group (by name) that already exists is left untouched,
 * so running it twice never creates duplicates and never changes real data.
 */
#[AsCommand(name: 'app:demo-data', description: 'Crée les comptes, groupes, messages, ressources et événements de démonstration')]
final class DemoDataCommand extends Command
{
    public const PASSWORD = 'Demo-Rades-2026!';

    /** email => [prenom, nom, filiere, annee, competences, biographie, avatar color] */
    private const STUDENTS = [
        'demo@isetr.tn' => ['Demo', 'StudyConnect', Filiere::MPDAM, Annee::M1, ['Symfony', 'React', 'Docker', 'SQL'], 'Compte de démonstration StudyConnect (MPDAM M1).', [252, 211, 77]],
        'yasmine.bensalah@isetr.tn' => ['Yasmine', 'Ben Salah', Filiere::MPDAM, Annee::M1, ['Symfony', 'React', 'Figma'], 'Étudiante en M1 MPDAM, je cherche un groupe pour le projet de Dév. Web.', [240, 138, 93]],
        'sami.gharbi@isetr.tn' => ['Sami', 'Gharbi', Filiere::DSI, Annee::L3, ['PHP', 'Symfony', 'MySQL'], 'Passionné de back-end, je prépare mon PFE.', [43, 179, 163]],
        'ines.hammami@isetr.tn' => ['Ines', 'Hammami', Filiere::BI, Annee::M1, ['Power BI', 'SQL', 'Python'], 'Data et tableaux de bord.', [123, 108, 246]],
        'youssef.mansouri@isetr.tn' => ['Youssef', 'Mansouri', Filiere::RESEAU, Annee::L3, ['CCNA', 'Linux', 'Cisco'], 'Réseaux et sécurité, je prépare la certification CCNA.', [76, 175, 114]],
        'nour.benali@isetr.tn' => ['Nour', 'Ben Ali', Filiere::IDERIA, Annee::M1, ['Python', 'Machine Learning'], 'IA et data science.', [224, 93, 138]],
    ];

    /** name => [creator email, filiere|null, quota, tags, description, other members, messages [email, text]] */
    private const GROUPS = [
        'Projet Dév. Web MPDAM' => ['yasmine.bensalah@isetr.tn', Filiere::MPDAM, 4, ['PFE', 'Symfony', 'React'], 'Application Symfony 7.4 + React avec authentification JWT. On cherche 2 membres.',
            ['sami.gharbi@isetr.tn'],
            [['yasmine.bensalah@isetr.tn', 'Bienvenue Sami ! On se répartit les modules demain ?'], ['sami.gharbi@isetr.tn', "Parfait, je prends l'API des groupes."]]],
        'Révision Réseaux CCNA 2' => ['youssef.mansouri@isetr.tn', Filiere::RESEAU, 6, ['CCNA', 'OSPF', 'Cisco'], 'Révisions hebdomadaires pour l’examen CCNA 2 : OSPF, VLAN, ACL.',
            ['sami.gharbi@isetr.tn'],
            [['youssef.mansouri@isetr.tn', "J'ai ajouté les exercices OSPF corrigés."], ['sami.gharbi@isetr.tn', 'Merci ! Révision jeudi 14h, salle TI9 ?']]],
        'Atelier Machine Learning' => ['nour.benali@isetr.tn', Filiere::IDERIA, 6, ['Python', 'ML'], 'On forme les équipes pour le hackathon : notebooks, scikit-learn et présentation.',
            ['ines.hammami@isetr.tn'],
            [['nour.benali@isetr.tn', 'Rendez-vous samedi pour le hackathon, on forme les équipes sur place.']]],
        'Data Mining et Power BI' => ['ines.hammami@isetr.tn', Filiere::BI, 3, ['PowerBI', 'SQL'], 'Projet BI : nettoyage des données et tableaux de bord.',
            ['demo@isetr.tn', 'yasmine.bensalah@isetr.tn'],
            [['demo@isetr.tn', 'Salut ! On se voit jeudi pour Power BI ? 📊'], ['ines.hammami@isetr.tn', "J'ai mis le jeu de données sur le Drive."]]],
        'PFE : plateforme e-learning' => ['demo@isetr.tn', Filiere::DSI, 4, ['PFE', 'Symfony', 'React'], 'Recherche 2 membres qui codent en Symfony et React pour un PFE.',
            [],
            []],
    ];

    /** group name => resources [type, titre, description, tags, url|null] (author = the group's administrator) */
    private const RESSOURCES = [
        'Projet Dév. Web MPDAM' => [
            ['DOCUMENT', 'Cours Symfony 7, chapitre 4 : Doctrine ORM', 'Entités, relations et migrations Doctrine.', ['Symfony', 'Doctrine'], null],
            ['LIEN', 'Documentation officielle Symfony', 'La référence pour tout le projet.', ['Symfony', 'Doc'], 'https://symfony.com/doc/current/index.html'],
            ['LIEN', 'Apprendre React', 'Le tutoriel officiel de React.', ['React'], 'https://react.dev/learn'],
        ],
        'Révision Réseaux CCNA 2' => [
            ['DOCUMENT', 'VLAN et routage inter-VLAN', 'Résumé du chapitre avec exercices corrigés.', ['CCNA', 'VLAN'], null],
        ],
        'Data Mining et Power BI' => [
            ['LIEN', 'Documentation Power BI', 'Mesures DAX et tableaux de bord.', ['PowerBI', 'DAX'], 'https://learn.microsoft.com/fr-fr/power-bi/'],
        ],
    ];

    /**
     * Events, dated from today (Tunis time) so the demo always shows upcoming ones.
     * titre => [group name|null (public), organizer, type, in N days, start "HH:MM", hours, lieu, visio, capacite, description, participants]
     */
    private const EVENEMENTS = [
        'Révision OSPF et VLAN' => ['Révision Réseaux CCNA 2', 'youssef.mansouri@isetr.tn', TypeEvenement::REVISION, 2, '14:00', 2, 'Salle TI9', null, 6, 'Exercices corrigés OSPF multi-zones et VLAN. Apportez vos cahiers de TP.', ['sami.gharbi@isetr.tn']],
        'Point d’avancement du projet' => ['Projet Dév. Web MPDAM', 'yasmine.bensalah@isetr.tn', TypeEvenement::REUNION, 3, '10:00', 1, null, 'https://meet.google.com/abc-defg-hij', null, 'Démo des modules terminés et répartition du prochain sprint.', ['sami.gharbi@isetr.tn']],
        'Atelier Power BI : mesures DAX' => ['Data Mining et Power BI', 'ines.hammami@isetr.tn', TypeEvenement::ATELIER, 4, '14:00', 2, 'Labo BI 2', null, null, 'Mesures DAX, relations et premier tableau de bord sur notre jeu de données.', ['demo@isetr.tn']],
        'Hackathon Machine Learning' => ['Atelier Machine Learning', 'nour.benali@isetr.tn', TypeEvenement::ATELIER, 5, '09:00', 8, 'Bibliothèque ISET Rades', null, 20, 'Équipes de 3 à 4, notebooks Python et présentation à 16h.', ['ines.hammami@isetr.tn']],
        'Journée portes ouvertes du département TI' => [null, 'demo@isetr.tn', TypeEvenement::AUTRE, 9, '09:00', 7, 'ISET Rades, bloc TI', null, null, 'Présentation des filières, des projets étudiants et des clubs. Ouvert à tous.', ['yasmine.bensalah@isetr.tn', 'nour.benali@isetr.tn']],
        'Soutenance blanche PFE' => ['PFE : plateforme e-learning', 'demo@isetr.tn', TypeEvenement::SOUTENANCE, 12, '09:30', 3, 'Amphi B', null, 15, 'Répétition de la soutenance : 20 min de présentation, 10 min de questions.', []],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EtudiantRepository $etudiants,
        private readonly GroupRepository $groups,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly PhotoStorage $photos,
        private readonly RessourceRepository $ressources,
        private readonly MembershipRepository $memberships,
        private readonly RessourceFileStorage $files,
        private readonly EvenementRepository $evenements,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('StudyConnect – données de démonstration');

        /** @var array<string, Etudiant> $students */
        $students = [];
        $rows = [];
        foreach (self::STUDENTS as $email => [$prenom, $nom, $filiere, $annee, $skills, $bio, $color]) {
            $existing = $this->etudiants->findOneBy(['email' => $email]);
            if ($existing !== null) {
                $students[$email] = $existing;
                $rows[] = [$email, 'déjà présent (inchangé)'];
                continue;
            }

            $e = (new Etudiant())
                ->setPrenom($prenom)->setNom($nom)->setEmail($email)
                ->setFiliere($filiere)->setAnnee($annee)
                ->setCompetences($skills)->setBiographie($bio);
            $e->setMotDePasse($this->hasher->hashPassword($e, self::PASSWORD));
            $e->setPhoto($this->photos->store($this->avatar($color)));
            $this->em->persist($e);
            $students[$email] = $e;
            $rows[] = [$email, 'créé'];
        }
        $this->em->flush();
        $io->section('Comptes (mot de passe : ' . self::PASSWORD . ')');
        $io->table(['Email', 'État'], $rows);

        $rows = [];
        foreach (self::GROUPS as $name => [$creator, $filiere, $quota, $tags, $description, $members, $messages]) {
            if ($this->groups->findOneBy(['nom' => $name]) !== null) {
                $rows[] = [$name, 'déjà présent (inchangé)'];
                continue;
            }

            $group = (new Group($students[$creator]))
                ->setNom($name)->setDescription($description)->setFiliere($filiere)
                ->setQuota($quota)->setTags($tags);
            new Membership($students[$creator], $group, GroupRole::ADMIN);
            foreach ($members as $email) {
                new Membership($students[$email], $group);
            }
            $this->em->persist($group);
            foreach ($messages as [$email, $text]) {
                $this->em->persist(new Message($group, $students[$email], $text));
            }
            $rows[] = [$name, sprintf('créé (%d/%d membres, %d messages)', 1 + count($members), $quota, count($messages))];
        }
        $this->em->flush();
        $io->section('Groupes');
        $io->table(['Groupe', 'État'], $rows);

        // Resources: only in groups that have none yet (never touches existing content).
        $rows = [];
        foreach (self::RESSOURCES as $groupName => $items) {
            $group = $this->groups->findOneBy(['nom' => $groupName]);
            if ($group === null) {
                continue;
            }
            if ($this->ressources->count(['groupe' => $group]) > 0) {
                $rows[] = [$groupName, 'a déjà des ressources (inchangé)'];
                continue;
            }
            $admin = $this->memberships->findOneBy(['groupe' => $group, 'role' => GroupRole::ADMIN])?->getEtudiant();
            if ($admin === null) {
                continue;
            }
            foreach ($items as [$type, $titre, $description, $tags, $url]) {
                $r = (new Ressource($group, $admin, TypeRessource::from($type), $titre))
                    ->setDescription($description)
                    ->setTags($tags);
                if ($url !== null) {
                    $r->setUrl($url);
                } else {
                    $stored = $this->files->store($this->pdf($titre));
                    $r->setFichier($stored['nom'], $stored['chemin'], $stored['mime'], $stored['taille']);
                }
                $this->em->persist($r);
            }
            $rows[] = [$groupName, sprintf('%d ressource(s) créée(s)', count($items))];
        }
        $this->em->flush();
        $io->section('Ressources');
        $io->table(['Groupe', 'État'], $rows ?: [['—', 'aucun groupe de démonstration']]);

        // Events: by title, only those that don't exist yet.
        $rows = [];
        $tunis = new \DateTimeZone('Africa/Tunis');
        foreach (self::EVENEMENTS as $titre => [$groupName, $organizer, $type, $inDays, $time, $hours, $lieu, $visio, $capacite, $description, $participants]) {
            if ($this->evenements->findOneBy(['titre' => $titre]) !== null) {
                $rows[] = [$titre, 'déjà présent (inchangé)'];
                continue;
            }
            $group = $groupName !== null ? $this->groups->findOneBy(['nom' => $groupName]) : null;
            if ($groupName !== null && $group === null) {
                continue;
            }
            $debut = (new \DateTimeImmutable('today', $tunis))->modify("+{$inDays} days {$time}");
            $e = (new Evenement($group, $students[$organizer], $type, $titre, $debut, $debut->modify("+{$hours} hours")))
                ->setDescription($description)->setLieu($lieu)->setLienVisio($visio)->setCapacite($capacite);
            $this->em->persist($e);
            foreach ([$organizer, ...$participants] as $email) {
                $this->em->persist(new Participation($students[$email], $e));
            }
            $rows[] = [$titre, sprintf('créé (%d participant(s))', 1 + count($participants))];
        }
        $this->em->flush();
        $io->section('Événements');
        $io->table(['Événement', 'État'], $rows);

        $io->success('Données de démonstration prêtes. Connectez-vous avec demo@isetr.tn / ' . self::PASSWORD);

        return Command::SUCCESS;
    }

    /** A real one-page PDF showing the title (built by hand: no PDF library needed). */
    private function pdf(string $title): UploadedFile
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], iconv('UTF-8', 'Windows-1252//TRANSLIT', $title) ?: $title);
        $stream = "BT /F1 20 Tf 60 760 Td ($text) Tj 0 -30 Td /F1 12 Tf (StudyConnect - ressource de demonstration) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($stream) . " >>\nstream\n$stream\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }
        $pdf .= 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";

        $path = tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($path, $pdf);
        $name = trim(preg_replace('/[^\p{L}\p{N} ,.-]+/u', ' ', $title) ?? 'document') . '.pdf';

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    /** Simple generated avatar (colored background + silhouette), stored like an uploaded photo. */
    private function avatar(array $rgb): UploadedFile
    {
        $img = imagecreatetruecolor(400, 400);
        imagefill($img, 0, 0, imagecolorallocate($img, ...$rgb));
        $navy = imagecolorallocate($img, 28, 34, 96);
        imagefilledellipse($img, 200, 155, 150, 150, $navy);
        imagefilledellipse($img, 200, 400, 300, 260, $navy);

        $path = tempnam(sys_get_temp_dir(), 'avatar') . '.png';
        imagepng($img, $path);
        imagedestroy($img);

        return new UploadedFile($path, 'avatar.png', 'image/png', null, true);
    }
}
