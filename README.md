# StudyConnect

Réseau social étudiant de l'ISET Rades (département Technologies de l'Informatique) : former des groupes de travail, partager des ressources et s'entraider, de la L1 au M2.

Projet du module Dév. Web — Mastère MPDAM, 2026/2027.

| Couche | Technologies |
|---|---|
| Backend (API REST) | Symfony 7.4, PHP 8.3, Doctrine ORM 3, LexikJWTAuthenticationBundle, Symfony Mailer |
| Frontend (SPA) | React 19, React Router 7, Axios, Bootstrap 5, Vite |
| Base de données | MySQL 8 (migrations Doctrine) |
| DevOps | Docker / Docker Compose, PHPUnit, Postman |

## Avancement

| Sprint | Module | État |
|---|---|---|
| 1 | Authentification JWT (inscription avec photo obligatoire, connexion, mot de passe oublié par email) | ✅ |
| 2 | Profil utilisateur (profil public, modification, compétences, photo recadrée) | ✅ |
| 3 | Groupes de travail (création, adhésion, départ, administration, filtres) | ✅ |
| 4+ | Chat temps réel, ressources, événements, notifications | à venir |

---

## Lancer le projet

### Prérequis

- **Docker Desktop** (démarré : « Engine running »)
- **Git**

Rien d'autre : PHP, MySQL, Node et nginx tournent dans Docker.

### Première installation

```powershell
git clone https://github.com/benkhlifaaziz148-droid/study-connect.git
cd study-connect
```

**1. Créer le fichier `.env` à la racine** (il n'est pas dans Git car il contient des secrets). Mettez des valeurs aléatoires de votre choix :

```dotenv
APP_SECRET=une_longue_chaine_aleatoire_de_64_caracteres
DB_PASSWORD=MotDePasseMySQL123
DB_ROOT_PASSWORD=MotDePasseRootMySQL456
JWT_PASSPHRASE=une_autre_chaine_aleatoire
```

> Évitez les caractères `@ : / # %` dans `DB_PASSWORD` (ils cassent l'URL de connexion).

**2. Démarrer les conteneurs** (le premier build prend quelques minutes) :

```powershell
docker compose up -d --build
```

**3. Générer les clés JWT** (une seule fois), puis reconstruire le backend pour les inclure :

```powershell
docker compose exec php php bin/console lexik:jwt:generate-keypair
docker compose up -d --build php
```

**4. Créer les tables** :

```powershell
docker compose exec -u www-data php php bin/console doctrine:migrations:migrate -n
```

> Lancez toujours les commandes `bin/console` avec `-u www-data` (l'utilisateur du serveur PHP), sinon le cache Symfony est créé avec le mauvais propriétaire.

**5. Ouvrir l'application** : http://localhost:8080 → « Créer un compte ».

### Adresses

| Service | URL |
|---|---|
| Application React | http://localhost:8080 |
| API Symfony | http://localhost:8080/api (santé : `/api/health`) |
| Mailpit (emails de test, ex. mot de passe oublié) | http://localhost:8025 |
| MySQL (DBeaver, Workbench…) | `localhost:3306`, utilisateur `app`, mot de passe = `DB_PASSWORD` |

### Commandes utiles

```powershell
docker compose up -d --build          # démarrer / reconstruire après un git pull
docker compose down                   # arrêter (les données sont conservées)
docker compose logs -f php            # voir les erreurs du backend
docker compose run --rm php-test      # lancer les tests PHPUnit
docker compose exec -u www-data php php bin/console doctrine:migrations:migrate -n   # après un pull avec nouvelles migrations
```

### Développement du frontend avec rechargement à chaud (optionnel)

```powershell
cd frontend
npm install
npm run dev     # http://localhost:5173, l'API est relayée vers le Docker sur :8080
```

---

## Tests

```powershell
docker compose run --rm php-test
```

14 tests PHPUnit (base séparée `app_test`, jamais les vraies données) :

- **Auth** : inscription sans photo refusée, mot de passe haché + photo 400×400, connexion JWT, 401 sans token.
- **Profil** : modification et nettoyage des compétences, données invalides (422), profil public sans email, validation réelle des images.
- **Groupes** : créateur administrateur, quota atteint (409), double adhésion (409), Voter (403 pour un membre), transfert du rôle avant départ, filtres multicritères.

L'image de test (`target: test` du Dockerfile) contient PHPUnit ; l'image de production n'a aucune dépendance de développement.

## Documentation de l'API

Collection Postman : [`docs/postman/StudyConnect.postman_collection.json`](docs/postman/StudyConnect.postman_collection.json)
(Postman → Import → exécutez d'abord « Auth › Connexion » : le token est enregistré automatiquement).

Toutes les routes sauf l'inscription, la connexion et le mot de passe oublié exigent l'en-tête `Authorization: Bearer <token>` (valable 1 h). Les erreurs sont toujours en JSON : `{ "code", "message", "violations": [{ "propertyPath", "title" }] }`.

| Méthode | Route | Description |
|---|---|---|
| POST | `/api/register` | Inscription (multipart, `photo` obligatoire) |
| POST | `/api/login` | Connexion → `{ token }` |
| POST | `/api/forgot-password` | Envoie un lien de réinitialisation (30 min) |
| POST | `/api/reset-password` | Nouveau mot de passe avec le token du lien |
| GET / PUT | `/api/me` | Mon profil / le modifier |
| POST | `/api/me/photo` | Changer ma photo (redimensionnée en 400×400) |
| GET | `/api/etudiants/{id}` | Profil public d'un étudiant (sans email) |
| GET | `/api/competences?q=` | Suggestions de compétences |
| GET / POST | `/api/groupes` | Lister (filtres `q`, `filiere`, `statut`, `mine`, `page`) / créer |
| GET | `/api/groupes/suggestions` | Groupes ouverts correspondant à mes compétences |
| GET / PUT / DELETE | `/api/groupes/{id}` | Détail / modifier (admin) / supprimer (admin) |
| POST | `/api/groupes/{id}/rejoindre` | Rejoindre (409 si complet ou déjà membre) |
| POST | `/api/groupes/{id}/quitter` | Quitter |
| DELETE | `/api/groupes/{id}/membres/{etudiantId}` | Retirer un membre (admin) |
| POST | `/api/groupes/{id}/membres/{etudiantId}/admin` | Transférer le rôle d'administrateur |

## Structure

```
study-connect/
├── backend/                 API Symfony
│   ├── src/Controller/      Auth, Profile, Photo, PasswordReset, Group
│   ├── src/Entity/          Etudiant, ResetPasswordToken, Group, Membership
│   ├── src/Dto/             Validation des requêtes (RegisterRequest, GroupRequest…)
│   ├── src/Security/Voter/  GroupVoter (droits d'administration)
│   ├── src/Service/         PhotoStorage, GroupMembershipService…
│   ├── migrations/          Migrations Doctrine
│   └── tests/               Tests PHPUnit
├── frontend/                SPA React (pages/, components/, api/)
├── docker/                  nginx (sert le React + relaie /api vers PHP), init MySQL
├── docs/postman/            Collection Postman
└── docker-compose.yml       php, nginx, database (MySQL 8), mailpit, php-test
```

## Workflow Git

- `main` reste toujours fonctionnelle.
- Une branche par fonctionnalité : `git checkout -b feature/chat`.
- Pull Request sur GitHub, relue par un autre membre avant la fusion.
- Après un `git pull` : `docker compose up -d --build`, puis la commande de migration si de nouvelles migrations sont arrivées.

**Ne jamais committer** le fichier `.env` racine ni les clés `backend/config/jwt/*.pem` (déjà exclus par `.gitignore`).

## Emails réels (optionnel)

Par défaut, tous les emails arrivent dans Mailpit. Pour envoyer de vrais emails (ex. Gmail avec un mot de passe d'application), ajoutez dans `.env` :

```dotenv
MAILER_DSN=smtp://votre.adresse%40gmail.com:MOT_DE_PASSE_APPLICATION@smtp.gmail.com:587
MAILER_FROM=votre.adresse@gmail.com
```

puis `docker compose up -d php`.
