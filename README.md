# StudyConnect

Réseau social étudiant de l'ISET Rades (département Technologies de l'Informatique) : former des groupes de travail, partager des ressources et s'entraider, de la L1 au M2.

Projet du module Dév. Web — Mastère MPDAM, 2026/2027.

| Couche | Technologies |
|---|---|
| Backend (API REST) | Symfony 7.4, PHP 8.3, Doctrine ORM 3, LexikJWTAuthenticationBundle, Symfony Mailer |
| Frontend (SPA) | React 19, React Router 7, Axios, Bootstrap 5, Vite |
| Base de données | MySQL 8 (migrations Doctrine) |
| Temps réel | Mercure (Server-Sent Events) via symfony/mercure-bundle |
| Intégration | Google Agenda : OAuth 2.0 + Google Calendar API v3 (Symfony HttpClient) |
| DevOps | Docker / Docker Compose, PHPUnit, Postman |

## Avancement

| Sprint | Module | État |
|---|---|---|
| 1 | Authentification JWT (inscription avec photo obligatoire, connexion, mot de passe oublié par email) | ✅ |
| 2 | Profil utilisateur (profil public, modification, compétences, photo recadrée) | ✅ |
| 3 | Groupes de travail (création, adhésion, départ, administration, filtres) | ✅ |
| 4 | Ressources pédagogiques (documents, liens, tags, likes, commentaires, recherche) | ✅ |
| 5 | Discussion de groupe en temps réel (Mercure), « en train d'écrire… » | ✅ |
| 6 | Événements (calendrier, inscriptions, places limitées) et synchronisation **Google Agenda** (OAuth 2.0) | ✅ |
| 7 | Notifications en temps réel (messages, groupes, événements, ressources), regroupement, rappels, préférences | ✅ |
| — | Recherche globale (barre du haut) : groupes, ressources, étudiants, événements | ✅ |
| — | **Assistant IA** : réponses avec sources à partir des documents de ses groupes, ou connaissances générales sinon (Gemini + Chroma) | ✅ |
| — | Espace administrateur : statistiques, comptes (suspension, rôle, suppression), modération de tout le contenu, annonces | ✅ |
| 8 | Déploiement en ligne | à venir |

Diagrammes UML (cas d'utilisation et classes, par sprint) : [`docs/uml/`](docs/uml/).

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
MERCURE_JWT_SECRET=une_chaine_aleatoire_d_au_moins_32_caracteres_pour_le_chat
# Optionnel : synchronisation Google Agenda (voir « Google Agenda » plus bas)
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
```

> Évitez les caractères `@ : / # %` dans `DB_PASSWORD` (ils cassent l'URL de connexion).
> `MERCURE_JWT_SECRET` doit faire **au moins 32 caractères** (sinon la discussion en temps réel ne se connecte pas).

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

**5. Charger les données de démonstration** (6 comptes avec photo, 5 groupes, des messages, 5 ressources) :

```powershell
docker compose exec -u www-data php php bin/console app:demo-data
```

Sans risque : un compte ou un groupe qui existe déjà n'est jamais modifié, on peut relancer la commande.

**6. Ouvrir l'application** : http://localhost:8080 → connexion avec un compte de démonstration :

| Compte | Mot de passe |
|---|---|
| `demo@isetr.tn` (MPDAM M1) | `Demo-Rades-2026!` |
| `yasmine.bensalah@isetr.tn`, `sami.gharbi@isetr.tn`, `ines.hammami@isetr.tn`, `youssef.mansouri@isetr.tn`, `nour.benali@isetr.tn` | `Demo-Rades-2026!` |

Pour tester la discussion en temps réel : ouvrez deux navigateurs (ou une fenêtre de navigation privée) avec deux comptes membres du même groupe, par exemple **demo** et **yasmine** dans « Data Mining et Power BI ».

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

77 tests PHPUnit (base séparée `app_test`, jamais les vraies données) :

- **Auth** : inscription sans photo refusée, mot de passe haché + photo 400×400, connexion JWT, 401 sans token.
- **Profil** : modification et nettoyage des compétences, données invalides (422), profil public sans email, validation réelle des images.
- **Groupes** : créateur administrateur, quota atteint (409), double adhésion (409), Voter (403 pour un membre), transfert du rôle avant départ, filtres multicritères.
- **Discussion** : message enregistré et publié sur le topic du groupe, non-membre refusé (403), messages vides/trop longs (422), pagination de l'historique, anti-spam (429) et « en train d'écrire », cookie Mercure limité à mes groupes, boîte « Messages » (dernier message par groupe).
- **Ressources** : document partagé et téléchargé par un autre membre, faux fichiers refusés (texte renommé .pdf, .exe, HTML, > 10 Mo), liens validés (`javascript:` et `ftp:` refusés), accès réservé aux membres, un seul like par étudiant, droits de suppression (auteur ou admin), recherche par mot-clé/tag/type, fichiers supprimés avec le groupe.
- **Événements** : événement de groupe réservé aux membres, événement public visible par tous, organisateur inscrit automatiquement, dates invalides refusées (fin avant début, date passée, sans fuseau horaire, plus de 7 jours), inscription idempotente et places limitées (409 si complet), droits de modification/suppression (organisateur ou admin du groupe), période du calendrier et filtre « mes inscriptions », inscriptions annulées quand on quitte le groupe.
- **Google Agenda** : URL de connexion (state, PKCE S256, scope limité `calendar.app.created`, cookie HttpOnly), callback refusé depuis un autre navigateur ou rejoué, accès agenda décoché refusé, jetons chiffrés en base, événement ajouté / mis à jour / retiré du calendrier « StudyConnect », déconnexion (calendrier supprimé, accès révoqué), Google en panne ou accès retiré sans bloquer l'application, calendrier supprimé par l'étudiant recréé.
- **Notifications** : messages regroupés (« 3 nouveaux messages… ») et poussés sur le topic privé de l'étudiant, lus à l'ouverture de la discussion, notifications de groupe (nouveau membre, rôle d'admin, retrait, suppression), d'événement (nouveau, inscriptions regroupées, modification, annulation, aucun envoi pour un événement public), de ressource (partage, likes regroupés, commentaire, jamais pour ses propres actions), lecture/suppression limitées à ses notifications (404 sinon), préférences par catégorie, rappel unique 24 h avant un événement.
- **Recherche globale** : groupes, ressources, étudiants (par compétence ou « prénom nom » dans les deux sens) et événements en un appel, ressources et événements limités à mes groupes, jamais l'email, requêtes trop courtes ignorées, limite respectée, jokers `%` et `_` échappés.
- **Administration** : accès réservé à ROLE_ADMIN (403 sinon), statistiques, compte suspendu refusé à la connexion et jeton en cours refusé immédiatement, réactivation, nomination/retrait du rôle, impossible de se suspendre/supprimer/rétrograder soi-même, suppression d'un compte (groupe sans autre membre supprimé, rôle d'admin transmis au plus ancien membre, messages conservés en « Ancien membre »), modération des groupes, ressources, événements, messages et commentaires, annonce reçue même avec toutes les catégories coupées (liens externes refusés), commande `app:admin:create`.
- **Sécurité** : chaque route refuse un visiteur non connecté (401) et chaque route d'administration refuse un étudiant (403), mots de passe erronés, emails de réinitialisation et requêtes limités (429), sessions ouvertes coupées après une réinitialisation.
- **Données de démo** : `app:demo-data` crée le jeu de données et peut être relancée sans doublon.

Les tests ne contactent ni le hub Mercure ni Google : un enregistreur (`tests/Support/RecordingRealtimePublisher.php`) remplace la publication Mercure, et un faux Google (`tests/Support/FakeGoogleApi.php`, branché sur le `MockHttpClient` de Symfony) répond aux appels OAuth et Calendar comme le vrai service.

L'image de test (`target: test` du Dockerfile) contient PHPUnit ; l'image de production n'a aucune dépendance de développement.

## Sécurité

**Rôles et droits** : `ROLE_USER` (tout étudiant) et `ROLE_ADMIN` (`/api/admin/*`), vérifiés à chaque requête dans la base. Les droits sur un groupe, une ressource ou un événement dépendent de l'appartenance au groupe (Voters dans `backend/src/Security/Voter`). Une nouvelle route publique doit être ajoutée à la liste de `SecurityTest`, sinon les tests échouent.

**Limites de requêtes** (réglables dans `backend/config/packages/framework.yaml`, réponse 429) :

| Action | Limite |
|---|---|
| Toutes les requêtes | 240 / min par étudiant, 1200 / min par adresse IP |
| Modifications (POST, PUT, DELETE) | 60 / min par étudiant |
| Envoi de fichiers et de photos | 20 / 10 min par étudiant |
| Mots de passe erronés | 5 / 15 min par compte et adresse IP, 100 / 15 min par adresse IP |
| Inscriptions | 60 / h par adresse IP |
| Réinitialisation du mot de passe | 3 emails / 15 min par adresse email, 30 requêtes / 15 min par adresse IP |
| Messages de discussion | 10 toutes les 10 s par étudiant |
| Questions à l'assistant | 5 / min par étudiant |

**Sessions** : un jeton JWT dure 1 heure ; il est refusé dès que le compte est suspendu ou que le mot de passe change.

---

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
| GET | `/api/ressources` | Rechercher dans mes groupes (`q`, `tag`, `type`, `groupe`, `page`) |
| GET / POST | `/api/groupes/{id}/ressources` | Ressources d'un groupe / partager (multipart : `fichier` ou `url`, `tags[]`) |
| GET / DELETE | `/api/ressources/{id}` | Détail avec commentaires / supprimer (auteur ou admin) |
| GET | `/api/ressources/{id}/telecharger` | Télécharger le fichier (membres uniquement) |
| POST / DELETE | `/api/ressources/{id}/like` | Aimer / ne plus aimer |
| POST | `/api/ressources/{id}/commentaires` | Commenter |
| DELETE | `/api/commentaires/{id}` | Supprimer un commentaire (auteur ou admin) |
| GET | `/api/conversations` | Mes discussions : dernier message de chacun de mes groupes |
| GET | `/api/groupes/{id}/messages` | Historique de la discussion (`avant`, `apres`, `limit`) — membres uniquement |
| POST | `/api/groupes/{id}/messages` | Envoyer un message (2000 car. max, 10 / 10 s) |
| POST | `/api/groupes/{id}/ecrit` | Signal « en train d'écrire » (non enregistré) |
| GET | `/api/mercure/auth` | Cookie d'abonnement Mercure (topics de mes groupes) |
| GET | `/api/admin/stats` | Administration : chiffres clés, inscriptions sur 14 jours, étudiants par filière |
| GET | `/api/admin/etudiants` | Comptes avec email (`q`, `filiere`, `statut=actifs|suspendus|admins`, `page`) |
| GET / DELETE | `/api/admin/etudiants/{id}` | Détail (groupes, activité) / supprimer le compte |
| POST | `/api/admin/etudiants/{id}/suspendre` · `/reactiver` | Suspendre / réactiver un compte |
| PUT | `/api/admin/etudiants/{id}/role` | `{ "admin": true|false }` |
| GET / DELETE | `/api/admin/groupes`, `/ressources`, `/evenements`, `/messages`, `/commentaires` (+ `/{id}`) | Modération de tout le contenu |
| POST | `/api/admin/annonces` | `{ texte, lien }` : notification à tous les comptes actifs |
| GET | `/api/recherche?q=` | Recherche globale : `groupes`, `ressources` (mes groupes), `etudiants`, `evenements` à venir + `totaux` (`limit` ≤ 20, 2 caractères min.) |
| GET | `/api/notifications` | Mes notifications (`page`, `limit`, `nonLues=1`) + nombre de non lues |
| POST | `/api/notifications/{id}/lue` | Marquer une notification comme lue |
| POST | `/api/notifications/tout-lire` | Tout marquer comme lu |
| DELETE | `/api/notifications/{id}` | Supprimer une notification |
| GET / PUT | `/api/notifications/preferences` | Catégories activées (`messages`, `groupes`, `evenements`, `ressources`) |
| GET / POST | `/api/evenements` | Lister (`du`/`au` pour le calendrier, `groupe`, `mes=1`) / créer (groupe ou public) |
| GET / PUT / DELETE | `/api/evenements/{id}` | Détail avec participants / modifier / supprimer (organisateur ou admin du groupe) |
| POST / DELETE | `/api/evenements/{id}/participation` | « Je participe » (409 si complet) / « Je ne participe plus » |
| POST | `/api/evenements/{id}/google` | Réessayer l'ajout à mon Google Agenda |
| GET / DELETE | `/api/google` | État de la connexion Google Agenda / déconnecter |
| POST | `/api/google/connexion` | URL de consentement Google (OAuth 2.0) |
| GET | `/api/google/callback` | Retour de Google (public, protégé par state + cookie + PKCE) |

### Sécurité des fichiers (Ressources)

- Le **type réel** du fichier (signature binaire) doit correspondre à son extension : un texte renommé `.pdf` ou un exécutable est refusé.
- Formats : PDF, DOCX, PPTX, ZIP, JPG, PNG, WEBP — **10 Mo** maximum.
- Les fichiers sont enregistrés sous un **nom aléatoire** dans `storage/ressources`, **hors du dossier public** (volume Docker `ressources`) : aucun accès direct par URL, le téléchargement passe par l'API qui vérifie l'appartenance au groupe et envoie `Content-Disposition: attachment` + `X-Content-Type-Options: nosniff`.
- Supprimer une ressource ou un groupe supprime aussi les fichiers du disque.

### Temps réel (Mercure)

```
React ──POST /api/groupes/7/messages──► Symfony ──► MySQL (historique)
                                           └──publie──► hub Mercure ──SSE──► navigateurs des membres
React ◄──EventSource /.well-known/mercure (cookie mercureAuthorization)──┘
```

- Le hub tourne dans le conteneur `mercure` ; nginx le sert sur la même adresse que l'application (`/.well-known/mercure`), donc pas de CORS.
- Toutes les publications sont **privées** : le cookie `mercureAuthorization` (HttpOnly, JWT de courte durée) ne liste que les topics des groupes de l'étudiant.
- Si le hub est coupé, les messages restent enregistrés ; à la reconnexion le navigateur récupère ceux qu'il a manqués (`?apres=`).

## Structure

```
study-connect/
├── backend/                 API Symfony
│   ├── src/Controller/      Auth, Profile, Photo, PasswordReset, Group
│   ├── src/Entity/          Etudiant, ResetPasswordToken, Group, Membership, Ressource, Like, Commentaire, Message
│   ├── storage/ressources/  Fichiers partagés (volume Docker privé, jamais servi par nginx)
│   ├── src/Command/         app:demo-data (données de démonstration)
│   ├── src/Dto/             Validation des requêtes (RegisterRequest, GroupRequest…)
│   ├── src/Security/Voter/  GroupVoter (droits d'administration)
│   ├── src/Service/         PhotoStorage, GroupMembershipService…
│   ├── migrations/          Migrations Doctrine
│   └── tests/               Tests PHPUnit
├── frontend/                SPA React (pages/, components/, api/)
├── docker/                  nginx (sert le React + relaie /api vers PHP), init MySQL
├── docs/postman/            Collection Postman
└── docker-compose.yml       php, nginx, database (MySQL 8), mercure, mailpit, php-test
```

### Espace administrateur

Un compte administrateur (rôle `ROLE_ADMIN`) voit le lien **Administration** en haut du menu (`/admin`) :

| Onglet | Ce qu'on peut faire |
|---|---|
| Tableau de bord | Chiffres clés, inscriptions des 14 derniers jours, étudiants par filière, derniers inscrits |
| Étudiants | Rechercher (nom, email, compétence), filtrer (filière, actifs, suspendus, admins), voir le détail (groupes, activité), suspendre / réactiver, nommer ou retirer administrateur, supprimer le compte |
| Groupes, Ressources, Événements, Messages, Commentaires | Rechercher et supprimer n'importe quel contenu (fichiers supprimés du disque, participants prévenus, message retiré en direct des discussions) |
| Annonce | Envoyer une notification à tous les comptes actifs (non désactivable, lien vers une page de l'application uniquement) |

- **Suspension** : le compte ne peut plus se connecter (« Ce compte a été suspendu par un administrateur ») et son jeton en cours est refusé immédiatement (`UserChecker` sur les deux pare-feux).
- **Suppression d'un compte** : dans ses groupes, le membre le plus ancien devient administrateur ; un groupe sans autre membre est supprimé ; ses messages, ressources et événements restent (« Ancien membre »).
- Un administrateur ne peut pas se suspendre, se supprimer ni retirer son propre rôle.
- Les emails des étudiants ne sont visibles que dans l'administration.

**Créer un administrateur** (le mot de passe est demandé sans affichage et enregistré haché, jamais dans un fichier) :

```powershell
docker compose exec -u www-data php php bin/console app:admin:create admin@exemple.tn
```

La même commande donne le rôle à un compte existant. Ensuite, un administrateur peut en nommer d'autres depuis l'onglet Étudiants.

### Recherche globale

- Barre du haut : résultats pendant la frappe, regroupés par section, mots trouvés surlignés ; **Ctrl + K** ou **/** pour y aller, ↑ ↓ pour choisir, Entrée pour ouvrir, Échap pour fermer.
- Entrée sans sélection (ou l'icône loupe sur téléphone) → page `/recherche?q=…` avec tous les résultats par onglet.
- Chaque mot doit correspondre (« sami php ») ; les étudiants sont trouvés par prénom, nom, compétence ou filière.
- Mêmes règles que les modules : les ressources et les événements de groupe ne sortent que pour les membres.

### Notifications (Sprint 7)

```
Action (message, adhésion, événement, ressource…) ──► Notifier ──► MySQL (table notification)
                                                          └──► hub Mercure, topic privé /etudiants/{id} ──► cloche + alerte
```

| Catégorie | Quand | Qui est notifié |
|---|---|---|
| Messages | Nouveau message dans la discussion d'un groupe | Les autres membres (regroupé : « 3 nouveaux messages dans … ») |
| Groupes | Nouveau membre / rôle d'admin transféré / retrait / groupe supprimé | Les admins / le nouvel admin / l'étudiant retiré / les membres |
| Événements | Nouvel événement de groupe, inscription, modification, annulation, rappel 24 h avant | Les membres / l'organisateur (regroupé) / les participants |
| Ressources | Ressource partagée, like, commentaire | Les membres / l'auteur (likes et commentaires regroupés) |

- Jamais de notification pour sa propre action ; un événement **public** ne notifie personne (ce serait tous les étudiants).
- Les notifications répétitives sont **regroupées** tant qu'elles ne sont pas lues (clé + compteur) au lieu d'empiler des lignes.
- Ouvrir la discussion d'un groupe marque ses messages comme lus ; une notification qui concerne la page déjà ouverte est lue tout de suite (pas d'alerte).
- Rappels : créés au premier chargement des notifications dans les 24 h qui précèdent l'événement (pas de tâche planifiée à installer).
- Chaque étudiant peut **désactiver une catégorie** (page Notifications) : rien n'est alors enregistré ni envoyé.
- Le nombre de non lues apparaît sur la cloche, dans le menu et dans le titre de l'onglet (« (3) StudyConnect »).

### Assistant IA

```
Document partagé ──► Symfony ──► service ai (interne) : texte ──► l'IA choisit où couper ──► vecteurs (Chroma)
Question ──► Symfony : documents des groupes de l'étudiant ──► service ai : recherche DANS CETTE LISTE ──► Gemini ──► réponse + sources
```

- **Découpage par l'IA** : le modèle voit des lignes numérotées et indique seulement où commence chaque partie (un concept, un exercice avec sa solution…). Il n'écrit jamais le texte : rien n'est perdu ni modifié. Réponse inutilisable → découpage fixe.
- **Accès** : à chaque question, Symfony relit les groupes de l'étudiant ; quitter un groupe ou supprimer une ressource coupe l'accès tout de suite.
- Formats lus : PDF, DOCX, PPTX. Les images, les ZIP, les liens et les PDF scannés ne sont pas lus.
- Service arrêté : le reste de l'application fonctionne ; les documents manquants sont envoyés à la prochaine ouverture de la page « Assistant IA ».
- Activation : clé [Google AI Studio](https://aistudio.google.com/apikey) dans le `.env` racine (`GEMINI_API_KEY=…`), puis `docker compose up -d --build`. Aucune migration.
- Avec l'offre gratuite de Gemini : 15 requêtes par minute pour toute l'application, et Google peut utiliser les textes envoyés (cours et questions) pour améliorer ses produits.
- Tests du service : `docker compose run --rm --build ai-test`.

### Google Agenda (OAuth 2.0)

```
React ──POST /api/google/connexion──► Symfony : state (10 min, usage unique) + PKCE + cookie HttpOnly
   └──► accounts.google.com (consentement) ──► GET /api/google/callback?code=…&state=…
        Symfony échange le code ──► jetons CHIFFRÉS en base ──► redirection /evenements?google=connecte
« Je participe » / modification / suppression ──► Google Calendar API (calendrier « StudyConnect »)
```

- **Scope minimal** `calendar.app.created` : l'application crée un calendrier secondaire « StudyConnect » et ne peut voir ni modifier les autres agendas de l'étudiant.
- Le `state` est lié à l'étudiant **et** à son navigateur (cookie `SameSite=Lax`, `HttpOnly`) : impossible de rattacher son compte Google au compte StudyConnect de quelqu'un d'autre (et inversement). PKCE (S256) protège l'échange du code.
- Jetons chiffrés (libsodium, clé dérivée de `APP_SECRET`) ; le jeton d'accès est rafraîchi automatiquement.
- Identifiant d'événement Google déterministe (`sc000042`) : pas de doublon, même après une désinscription puis une réinscription.
- Google en panne ou accès retiré : l'action dans StudyConnect réussit quand même (la réponse indique `synchronisation: erreur | non_connecte`), et l'étudiant peut réessayer.

#### Configurer Google Agenda (une fois par équipe)

Sans configuration, les événements fonctionnent normalement : seule la carte « Google Agenda » est masquée.

1. [Google Cloud Console](https://console.cloud.google.com/) → créer un projet « StudyConnect ».
2. **API et services → Bibliothèque** → activer **Google Calendar API**.
3. **Écran de consentement OAuth** → type *Externe*, nom « StudyConnect », votre email ; scopes : `openid`, `email`, `.../auth/calendar.app.created` ; en mode *Test*, ajoutez les adresses Gmail de l'équipe dans **Utilisateurs test**.
4. **Identifiants → Créer → ID client OAuth** → type *Application Web* ; **URI de redirection autorisé** : `http://localhost:8080/api/google/callback` (ajoutez aussi celui du serveur en ligne, ex. `https://studyconnect.exemple.tn/api/google/callback`).
5. Copier l'ID et le secret dans le `.env` racine (`GOOGLE_CLIENT_ID=…`, `GOOGLE_CLIENT_SECRET=…`), puis `docker compose up -d php`.
6. Dans l'application : **Événements → Connecter Google Agenda**.

> Le secret client est un secret : uniquement dans le `.env` racine (jamais dans Git). L'URI de redirection est calculé à partir de `FRONTEND_URL` ; il peut être forcé avec `GOOGLE_REDIRECT_URI`.

## Workflow Git

- `main` reste toujours fonctionnelle.
- Une branche par fonctionnalité : `git checkout -b feature/chat`.
- Pull Request sur GitHub, relue par un autre membre avant la fusion.
- Après un `git pull` : `docker compose up -d --build`, puis la commande de migration si de nouvelles migrations sont arrivées.
- **Administration** : `docker compose up -d --build`, la migration, puis `app:admin:create` pour créer votre compte administrateur.
- **Sprint 7** : `docker compose up -d --build` puis la migration (table `notification`).
- **Sprint 6** : `docker compose up -d --build`, la migration, puis `app:demo-data` (ajoute 6 événements de démonstration). Google Agenda est optionnel (voir plus haut).
- **Sprint 4** : si vous aviez installé le projet avant, ajoutez la ligne `MERCURE_JWT_SECRET=…` (32 caractères min.) dans votre `.env`, puis `docker compose up -d --build`, la migration et `app:demo-data`.

**Ne jamais committer** le fichier `.env` racine ni les clés `backend/config/jwt/*.pem` (déjà exclus par `.gitignore`).

## Mise en ligne avec Cloudflare Tunnel

Le site est servi en HTTPS sur votre domaine Cloudflare depuis la machine où Docker tourne : aucun port à ouvrir, mais **la machine doit rester allumée**. Cloudflare n'héberge ni MySQL ni fichiers persistants pour des conteneurs ; pour un hébergement sans votre ordinateur, utilisez Railway (ci-dessous) ou un serveur avec cette même méthode.

1. Tableau de bord Cloudflare : **Networking > Tunnels > Create Tunnel**, puis copier le jeton (la longue valeur après `--token`).
2. Dans le tunnel : **Routes > Add route > Published application**, votre domaine, et l'adresse de service `http://nginx:8081`.
3. Dans le `.env` racine :

```dotenv
TUNNEL_TOKEN=votre_jeton
FRONTEND_URL=https://votre-domaine
```

4. Démarrer :

```powershell
docker compose --profile online up -d --build
```

**Sans domaine, pour une démonstration** : cette commande affiche une adresse temporaire, qui change à chaque lancement (ajouter `-Stop` pour revenir en local). La discussion y est actualisée toutes les 3 secondes au lieu du temps réel.

```powershell
powershell -ExecutionPolicy Bypass -File deploy\lien-temporaire.ps1
```

Arrêter la mise en ligne avec un domaine : `docker compose stop tunnel`. Avec Google Agenda, ajoutez `https://votre-domaine/api/google/callback` aux URI autorisées.

---

## Mise en ligne avec Railway (sans votre ordinateur)

Trois services dans un même projet Railway : `web` (React, Symfony et le temps réel dans un seul conteneur), `ai` (assistant) et `MySQL`. L'adresse `….up.railway.app` est permanente.

1. Sur [railway.com](https://railway.com) : nouveau projet, puis **+ New → Database → MySQL**.
2. **+ New → GitHub Repo** → ce dépôt, service nommé `web`. *Settings* : choisir la branche, *Healthcheck Path* `/api/health`. Ajouter un volume monté sur `/data`, puis **Networking → Generate Domain** (port `8080`).
3. Variables de `web` :

```dotenv
RAILWAY_DOCKERFILE_PATH=deploy/railway/Dockerfile
PORT=8080
APP_SECRET=valeur aléatoire
JWT_PASSPHRASE=valeur aléatoire
MERCURE_JWT_SECRET=valeur aléatoire, 32 caractères minimum
DATABASE_URL=${{MySQL.MYSQL_URL}}?serverVersion=8.0.32&charset=utf8mb4
FRONTEND_URL=https://${{RAILWAY_PUBLIC_DOMAIN}}
AI_URL=http://${{ai.RAILWAY_PRIVATE_DOMAIN}}:8000
ADMIN_EMAIL=votre adresse
ADMIN_PASSWORD=12 caractères minimum, une majuscule, un chiffre et un symbole
MAILER_DSN=voir Emails réels
MAILER_FROM=voir Emails réels
```

4. **+ New → GitHub Repo** → le même dépôt, service nommé `ai`, *Root Directory* `/ai`, volume monté sur `/data`, sans domaine public. Variables : `GEMINI_API_KEY` et `RAILWAY_RUN_UID=0` (droit d'écrire dans le volume).

Les migrations et le compte administrateur sont faits à chaque démarrage. Après le premier démarrage, supprimez `ADMIN_PASSWORD` : sinon il remplace votre mot de passe à chaque redémarrage. `LOAD_DEMO_DATA=1` ajoute les données de démonstration, dont un compte au mot de passe public : à éviter sur un vrai site. Chaque `git push` sur la branche choisie met le site à jour.

---

## Emails réels (mot de passe oublié)

Par défaut, tous les emails arrivent dans Mailpit (http://localhost:8025). Pour envoyer de vrais emails, il faut deux variables : en local dans le `.env` racine, en production dans les variables du service Railway. **Jamais dans un fichier commité.**

| Fournisseur | `MAILER_DSN` | Railway |
|---|---|---|
| Cloudflare, API HTTPS | `cloudflare+api://ID_COMPTE:JETON_API@default` | toutes les offres |
| Brevo, API HTTPS | `brevo+api://CLE_API@default` | toutes les offres |
| Brevo, SMTP | `brevo+smtp://IDENTIFIANT:CLE_SMTP@default` | offre Pro seulement |
| Gmail, mot de passe d'application | `smtp://votre.adresse%40gmail.com:MOT_DE_PASSE@smtp.gmail.com:587` | offre Pro seulement |

`MAILER_FROM` est l'adresse de l'expéditeur : elle doit être validée chez le fournisseur. Dans l'identifiant et le mot de passe, encodez les caractères spéciaux (`@` devient `%40`). Railway [bloque SMTP](https://docs.railway.com/networking/outbound-networking) sur ses offres Free, Trial et Hobby.

**Cloudflare** : il faut un domaine géré par le DNS de Cloudflare, ajouté dans *Compute > Email Service > Email Sending > Onboard Domain*, l'offre Workers Paid pour écrire à n'importe quelle adresse (l'offre gratuite n'envoie qu'aux adresses vérifiées du compte), et un jeton API avec la permission *Email Sending: Edit*. Code : `backend/src/Mailer`.

En production, `FRONTEND_URL` doit être l'adresse publique du site : c'est elle qui est utilisée dans le lien de réinitialisation.

Appliquer en local, puis envoyer un email de test :

```powershell
docker compose up -d php
docker compose exec php php bin/console mailer:test destinataire@exemple.tn --from=votre.expediteur@exemple.tn
```
