# AURELIA ACADEMY — version SaaS

Application de gestion scolaire (tableau de bord, élèves, classes, emploi du temps, notes, devoirs, paiements, messagerie, comptes d'accès) rendue utilisable par plusieurs écoles, avec une base de données et un serveur.

Le fichier `index.html` est **celui que tu as fourni, sans aucune modification**. Il contient toute l'application (HTML, CSS et JavaScript). Le serveur s'adapte à ce fichier, et non l'inverse.

## Structure

```
AureliaAcademy/
├── index.html              ton fichier, inchangé
├── api/
│   ├── bootstrap.php       fonctions communes (session, réponses JSON, isolation par école)
│   ├── auth.php            connexion, session, déconnexion
│   ├── data.php            lecture et sauvegarde des données d'une école
│   └── users.php           comptes d'accès (administration uniquement)
├── config/
│   └── database.php        connexion PostgreSQL (variables d'environnement)
├── database/
│   ├── schema.sql          tables : schools, users, school_data
│   ├── init.php            applique le schéma au démarrage, crée l'école de démo
│   ├── create_school.php   crée une école et son administrateur en ligne de commande
│   └── demo_data.json      données de l'école de démonstration
├── docker/
│   └── entrypoint.sh       démarrage du conteneur (port, base, Apache)
├── Dockerfile
├── .gitignore
└── README.md
```

Il n'y a pas de dossiers `css/` ni `js/` : le fichier fourni contient déjà son style et son code.

## Comment le serveur s'adapte au fichier

Le fichier appelle `../api/…`. Ce chemin fonctionne car `index.html` est servi à la racine du site, à côté du dossier `api/`.

Le fichier d'origine n'envoie pas de numéro de version lors des sauvegardes. Le serveur accepte donc ces sauvegardes directement. Si une version est envoyée, il la vérifie et refuse une écriture périmée.

Les migrations internes du fichier (renommage des noms de démo, classes de démonstration) sont marquées comme déjà faites pour chaque école. Une vraie école n'est donc jamais réécrite au premier chargement.

Le mot de passe des comptes de démonstration est `1234`, car c'est celui que tapent les boutons « accès rapides » du fichier. Les mots de passe des comptes créés par l'administration ont 4 caractères minimum, comme dans le fichier.

La liste des comptes est réservée à l'administration, comme dans le fichier.

## Lancer en local

Avec Docker (recommandé) :

```bash
docker run -d --name aurelia-db -e POSTGRES_USER=aurelia -e POSTGRES_PASSWORD=aurelia \
  -e POSTGRES_DB=aurelia -p 5432:5432 postgres:16

docker build -t aurelia .

docker run --rm -p 10000:10000 \
  -e DATABASE_URL="postgresql://aurelia:aurelia@host.docker.internal:5432/aurelia" \
  aurelia
```

Sous Linux, ajoute `--add-host=host.docker.internal:host-gateway` à la dernière commande. Ouvre ensuite http://localhost:10000.

Sans Docker (PHP 8.3 avec l'extension `pdo_pgsql` et une base PostgreSQL) :

```bash
export DB_HOST=localhost DB_NAME=aurelia DB_USER=aurelia DB_PASSWORD=aurelia
php database/init.php
php -S localhost:8000
```

Puis ouvre http://localhost:8000. **N'ouvre pas `index.html` par un double-clic** : voir le dépannage ci-dessous.

## Déployer sur Render

1. Mets le projet sur GitHub (ou GitLab).
2. Dans Render, crée une base : **New → PostgreSQL**. Copie l'**Internal Database URL** depuis l'onglet *Connect*.
3. Crée le service web : **New → Web Service**, choisis le dépôt, puis **Runtime : Docker**. Le plan gratuit suffit pour tester.
4. Dans l'onglet **Environment**, ajoute les variables ci-dessous, puis lance le déploiement.
5. Au premier démarrage, le conteneur crée les tables, puis l'école d'accès si tu as renseigné les variables `BOOTSTRAP_*`. Une fois connecté, supprime ces trois variables : elles ne servent qu'au premier démarrage et contiennent un mot de passe.

Variables à définir sur Render :

| Variable | Rôle |
|---|---|
| `DATABASE_URL` | L'Internal Database URL de la base créée à l'étape 2 |
| `BOOTSTRAP_SCHOOL_NAME` | Nom de la première école réelle (ex. `Lycée Pilote`) |
| `BOOTSTRAP_ADMIN_EMAIL` | E-mail de son administrateur |
| `BOOTSTRAP_ADMIN_PASSWORD` | Mot de passe de l'administrateur (4 caractères minimum) |
| `SEED_DEMO` | `1` pour créer l'école de démonstration, `0` en production |
| `DEMO_PASSWORD` | Mot de passe des comptes de démonstration (défaut : `1234`) |

Render fournit lui-même la variable `PORT` ; ne la modifie pas.

## Référence des variables d'environnement

| Variable | Défaut | Rôle |
|---|---|---|
| `DATABASE_URL` | — | URL complète de la base (prioritaire sur les autres) |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | `localhost`, `5432`, `aurelia`, `aurelia`, vide | Connexion détaillée, pour le local |
| `DB_SSLMODE` | `prefer` | Mettre `require` pour une base externe qui impose SSL |
| `PORT` | `10000` | Port d'écoute d'Apache (fourni par Render) |
| `SEED_DEMO` | `1` | Crée l'école de démonstration si elle n'existe pas |
| `DEMO_PASSWORD` | `1234` | Mot de passe des 5 comptes de démo, pris en compte à la création de l'école de démo. Si tu le changes, les boutons « accès rapides » du fichier ne se connecteront plus au serveur |
| `BOOTSTRAP_SCHOOL_NAME`, `BOOTSTRAP_ADMIN_EMAIL`, `BOOTSTRAP_ADMIN_PASSWORD` | vide | Crée une école et son administrateur au démarrage. Sans effet si l'e-mail existe déjà |

## Comptes de démonstration

Créés au premier démarrage si `SEED_DEMO=1`. Mot de passe : `1234` (ou la valeur de `DEMO_PASSWORD`).

| Profil | E-mail |
|---|---|
| Directeur (administrateur) | `directeur@a.tn` |
| Comptable | `compta@a.tn` |
| Enseignant | `prof@a.tn` |
| Parent | `parent@a.tn` |
| Élève | `eleve@a.tn` |

Les boutons « accès rapides » de la page de connexion remplissent ces comptes et se connectent au serveur.

## Ajouter une école et ses comptes

Une école réelle se crée de deux façons. La première est la variable `BOOTSTRAP_*` décrite plus haut, qui convient au plan gratuit. La seconde est la ligne de commande, depuis le Shell Render (plan payant) ou `docker exec` en local :

```bash
php database/create_school.php "Lycée Pilote" direction@pilote.tn "MotDePasse2026"
```

Ensuite, l'administrateur se connecte, saisit ses élèves, enseignants et parents, puis utilise **Comptes d'accès → Générer les comptes manquants** pour créer leurs identifiants. Les mots de passe ne s'affichent qu'une fois : il faut les remettre aux personnes concernées.

## Dépannage

| Ce que tu vois | Cause | Solution |
|---|---|---|
| Un double-clic sur `index.html` ouvre le tableau de bord, mais les données sont fictives et rien ne se sauvegarde | La page est ouverte depuis le disque : le fichier passe en mode local | Ouvre l'adresse du serveur (http://localhost:8000 ou l'adresse Render) |
| Avec Live Server ou `python -m http.server` : « Erreur serveur » pour un mauvais mot de passe, et les boutons d'accès rapide ouvrent un tableau de bord local | Le serveur ne fait pas tourner PHP | Utilise `php -S localhost:8000` ou Docker |
| « Failed to fetch » sur Render | Le service est en veille ou injoignable | Attends une minute, puis réessaie |
| « E-mail ou mot de passe incorrect. » | Identifiants erronés | Vérifie les identifiants, et `SEED_DEMO` / `DEMO_PASSWORD` pour la démo |
| « Erreur serveur » sans autre précision | Problème côté serveur, souvent la base | Regarde les journaux (*Logs*) du service sur Render, et vérifie `DATABASE_URL` |

Attention : quand le serveur ne répond pas, le fichier ouvre une copie locale sans prévenir. Si le tableau de bord ne montre pas tes vraies données, déconnecte-toi, attends que le serveur réponde, puis reconnecte-toi.

## Limites connues

Ces points viennent du fichier `index.html` fourni, que tu as demandé de ne pas modifier. Les corriger demanderait de le changer. Les points marqués *serveur* peuvent être traités sans toucher au fichier, mais les autres non.

**Droits non vérifiés par le serveur (serveur).** La sauvegarde envoie le document complet de l'école. Le serveur vérifie que l'utilisateur appartient à l'école, mais pas qu'il a le droit de modifier telle note ou tel paiement. Un utilisateur connecté qui envoie une requête modifiée pourrait écrire là où son profil ne l'autorise pas.

**Pas de contrôle de version.** Le fichier n'envoie pas de version. Si deux administrateurs modifient l'école en même temps, la dernière sauvegarde écrase l'autre. C'est vérifié : la modification de l'un disparaît.

**Mode local silencieux.** Si le serveur refuse la connexion ou ne répond pas, le fichier tente sa copie locale. Les comptes de démonstration y ont le mot de passe `1234`. Aucune donnée n'est envoyée au serveur, mais rien n'est sauvegardé, et le fichier n'affiche aucun signe de ce mode.

**Messagerie limitée.** Le fichier ne charge la liste des comptes que pour l'administrateur. Un enseignant ou un parent n'a donc aucun destinataire possible dans la messagerie.

**Identifiants en dur dans la page Comptes.** Le fichier affiche un tableau « Accès rapides de démonstration » avec un e-mail personnel et des mots de passe en clair (`Aurelia2026!`, `Test2026!`). Ils sont visibles de tous les administrateurs.

**Bouton « Préparer les 4 accès de démonstration ».** Sur les données de démo, il échoue avec un message qui mentionne « MySQL ». S'il trouvait un compte nommé `mme.salma.gharbi@ecole.tn` dans une vraie école, il réinitialiserait son mot de passe à `Test2026!`.

**Demandes de compte.** Le formulaire « Demander un compte » n'est pas envoyé au serveur : la demande reste sur le poste où elle a été saisie.

**Données dans le navigateur.** Le fichier garde une copie complète des données de l'école dans le stockage du navigateur. Sur un ordinateur partagé, ces données restent accessibles.

**Lecture élargie.** Un membre de l'école peut consulter toutes les données de son école dans les outils de développement de son navigateur.

**Mot de passe de démo connu.** `1234` est imposé par le fichier. Ne le laisse jamais sur une école réelle : mets `SEED_DEMO=0` en production.

**Données personnelles.** Il s'agit de données d'élèves, dont beaucoup sont mineurs. Vérifie les obligations applicables, notamment la loi organique n° 2004-63 sur la protection des données à caractère personnel en Tunisie, et le lieu d'hébergement.

**Pas de limitation des tentatives de connexion (serveur).** Un script peut tester des mots de passe sans limite. Il faut ajouter un blocage après plusieurs échecs.

**Fichiers stockés dans la base.** Les devoirs déposés sont intégrés au document JSON de l'école. Chaque sauvegarde réenvoie donc tous les fichiers.

**Sessions sur le plan gratuit.** Les sessions PHP sont stockées dans le conteneur. Une mise en veille ou un redémarrage déconnecte les utilisateurs.

**Sauvegardes.** Rien n'est sauvegardé automatiquement avec la base gratuite. Pour des données réelles, prévois des sauvegardes régulières (`pg_dump`) ou un plan avec sauvegardes automatiques.

**Plan gratuit de Render.** Le service se met en veille après une période d'inactivité, ce qui allonge le premier chargement. Les bases gratuites ont une durée de vie limitée ; consulte les conditions actuelles de Render avant de t'engager.

## Pour aller plus loin

Une version vraiment sûre demande deux choses : une API séparée par type de données, avec les droits vérifiés par le serveur, et un fichier `index.html` adapté pour l'utiliser. Je ne peux pas faire la seconde sans modifier ton fichier. Dis-moi si tu veux garder ce fichier tel quel pour une démonstration, ou si tu acceptes une version modifiée pour un usage réel.
