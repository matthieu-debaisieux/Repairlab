# RepairLab — application (backend Slim 4 + Medoo)

Ce dossier contient **le back** de RepairLab : routes, contrôleurs, règles métier, accès SQL, API JSON, scripts de base de données et tests. **Le front** (les pages HTML et la feuille de style) est à côté, dans [`files/frontend`](../frontend/README.md) : le back y prend les gabarits pour rendre les pages.

Ce fichier explique comment l'installer, la lancer, la tester, et comment le code est organisé. Les règles métier (R1, R3, R6…), la liste des pages et des routes et l'avancement du projet sont dans le [README principal](../../README.md). Le détail de l'API est dans le [contrat API](../../documentation/technique/contrat-api.md).

## Prérequis

- PHP 8.2 ou plus, avec les extensions `pdo_mysql` et `mbstring`.
- Composer.
- MySQL 8 (le code fonctionne aussi avec MySQL 5.7.24, celui de MAMP).

## Installation

1. Installer les dépendances (dans `files/backend`) :

   ```powershell
   composer install
   ```

2. Créer le fichier de configuration :

   ```powershell
   Copy-Item .env.example .env
   ```

   Il faut ensuite renseigner `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` et `DB_PASSWORD`. Avec MAMP sous Windows, c'est en général `127.0.0.1`, `3306`, `bts_web`, `root`, avec un mot de passe vide ou `root`. `APP_DEBUG=true` n'est à utiliser qu'en local, car les pages d'erreur affichent alors des détails techniques.

3. Créer la base et importer les scripts avec une seule commande, qui les rejoue **dans cet ordre** puis vérifie le résultat (voir aussi « Base de données : reconstruire, sauvegarder, restaurer » plus bas) :

   ```powershell
   composer db:rebuild
   ```


   | Script | Contenu |
   | --- | --- |
   | `database/01_schema.sql` | Les 11 tables, clés étrangères et index |
   | `database/02_seed.sql` | Jeu d'essai : utilisateurs, équipements, créneaux prioritaires, réservations, incidents, interventions |
   | `database/03_procedures.sql` | Procédure `sp_creer_reservation` : refus `DATE_PASSEE`, `PANNE_BLOQUANTE`, `CRENEAU_OCCUPE` |
   | `database/04_triggers.sql` | Triggers qui écrivent l'historique des incidents dans `HISTORIQUE_INCIDENT` (R6) |
   | `database/05_views.sql` | Vues `v_equipements_catalogue` et `v_incidents_suivi` |

   Avant une démonstration, `composer db:rebuild -- --yes` permet de repartir d'un jeu d'essai propre : les dates du jeu d'essai sont calculées à partir du jour de l'import.

4. Lancer le serveur :

   ```powershell
   composer serve
   ```

   L'application est alors sur http://127.0.0.1:8080/. La page http://127.0.0.1:8080/api/health permet de vérifier que le serveur répond.

Les comptes de démonstration (un administrateur, un technicien, quatre adhérents) sont listés dans le README principal. Leur mot de passe est indiqué en commentaire en tête de `database/02_seed.sql`.

## Base de données : reconstruire, sauvegarder, restaurer

Le script `bin/db.php` est lancé par trois commandes composer :

| Commande | Effet |
| --- | --- |
| `composer db:rebuild` | Crée la base du `.env` si besoin, rejoue `database/01` à `05`, puis vérifie 11 tables, 2 vues, la procédure, les 2 triggers et le jeu d'essai. Fonctionne en PHP seul : il découpe lui-même les scripts, y compris les blocs `DELIMITER //`. |
| `composer db:backup` | Sauvegarde complète avec `mysqldump --routines --triggers` dans `database/backups/` (exclu de Git). |
| `composer db:restore -- FICHIER` | Recharge une sauvegarde avec le client `mysql`, puis fait la même vérification. |

Options :
- `--database=NOM` vise une autre base que celle du `.env`, par exemple `--database=bts_web_test` ;
- `--yes` confirme l'écrasement d'une base qui contient déjà des tables ; sans lui, la commande refuse.

Avec composer, les options se placent après `--`, par exemple `composer db:rebuild -- --database=bts_web_test`.

Les outils `mysqldump` et `mysql` sont cherchés dans `MYSQL_BIN`, puis dans le `PATH`, puis dans les dossiers de MAMP.

Pour lancer les tests sur une base neuve sans toucher à la base de travail :

```powershell
composer db:rebuild -- --database=bts_web_test
$env:DB_NAME = 'bts_web_test'; composer test:db; Remove-Item Env:DB_NAME
```

## Organisation du code

Chaque requête suit le même chemin :

```text
Requête HTTP → routes/ → Middleware → Controller → Service → Repository → Medoo / PDO → MySQL
                                          │
                                          ├── page HTML (gabarit de files/frontend/templates/)
                                          └── JSON (adresses /api/...)
```

| Dossier | Rôle |
| --- | --- |
| `public/` | Point d'entrée `index.php`, qui charge la configuration et crée les objets. `router.php`, pour le serveur PHP intégré, sert `/assets/...` depuis `files/frontend/assets` et envoie le reste à l'application. |
| `config/settings.php` | Lit les variables du `.env` ou de l'environnement. |
| `routes/` | `web.php` pour les pages et formulaires, `api.php` pour les adresses `/api/...`, `auth.php` pour la connexion, l'espace personnel et le tableau de bord technicien. |
| `src/Middleware/` | `RequireRole` vérifie la connexion et le rôle (401 ou 403). `ApiWriteGuard` protège les écritures de l'API : `Content-Type: application/json` obligatoire et même origine. |
| `src/Controller/` | Lit la requête, appelle un service et répond en HTML ou en JSON. Ne contient aucune règle métier. |
| `src/Service/` | Les règles métier : réservations (R1, R3), incidents (R6, R3), interventions, tableau de bord technicien, authentification, catalogue. |
| `src/Repository/` | Accès SQL avec Medoo, requêtes préparées et transactions. Un repository par table principale. |
| `src/Domain/` | Les refus métier `ReservationRefusee` et `IncidentRefuse`. Chacun associe un code stable (par exemple `PANNE_BLOQUANTE`) à un statut HTTP et à un message. |
| `src/Http/` | Session et jeton CSRF, rendu des gabarits (`ViewRenderer` fournit à chaque page l'utilisateur connecté), lecture du JSON, réponses JSON. |
| `tests/` | Tests en ligne de commande (voir plus bas). |
| `docs/ARCHITECTURE.md` | Notes d'architecture héritées du starter de départ. |

### Conventions à respecter

- **Une règle, un seul endroit.** Une page HTML et l'adresse `/api/...` correspondante appellent la même méthode de service. Un refus est donc identique dans les deux canaux.
- **HTML ou JSON selon l'adresse.** Une adresse qui commence par `/api/` reçoit du JSON. Les autres reçoivent une page, ou une redirection `303` avec un message après un formulaire.
- **Refus métier.** Un service lève `ReservationRefusee::motif('CODE')` ou `IncidentRefuse::motif('CODE')`. Le contrôleur en tire le statut HTTP et le message. Pour ajouter un refus, on ajoute son code dans la table de la classe du domaine.
- **Sécurité.**
  - Chaque formulaire envoie le jeton `csrf`, vérifié par le contrôleur.
  - Chaque route protégée porte un `RequireRole`. Le service vérifie le rôle une seconde fois.
  - Tout affichage passe par la fonction d'échappement `$e()` des gabarits.
- **Accès concurrents.** Un changement d'état est fait par un `UPDATE` conditionnel (`WHERE statut = ...`), dans une transaction s'il touche plusieurs tables. Si rien n'a été modifié, l'utilisateur reçoit `409 ETAT_MODIFIE` (« rechargez la page »).
- **Heures.** PHP est en UTC et MySQL à l'heure locale. Les comparaisons avec l'heure courante se font donc dans MySQL (`NOW()`), jamais avec `date()` en PHP.

## Tests

Tests sans base de données (lecture du JSON : 415, 400, corps non objet) :

```powershell
composer test
```

Tests d'intégration sur la base (MySQL doit être démarré et la base importée) :

```powershell
composer test:db
```

`test:db` lance les neuf scripts de `tests/` (catalogue, réservations et R1, recette, R6, confirmation, EV-MAT-01, marquage et traitement R3, interventions). Chaque script crée ses propres lignes, les supprime à la fin, affiche un bilan `PASS / FAIL` et s'arrête avec un code d'erreur s'il y a un échec. Le README principal décrit ce que vérifie chaque fichier.

Ces tests appellent directement les services. Les parties purement HTTP (CSRF, 401, 415, redirections) se vérifient à la main dans le navigateur, ou avec `curl` sur `/api/...` après connexion.

## Limites connues

- Les extensions R8 (trois pannes), R9 (disponibilité) et R10 (validation qualité) ne sont pas encore implémentées.
- Les pages sont rendues côté serveur à partir des gabarits PHP de `files/frontend` : il n'y a pas d'application React. Avec Apache (MAMP) au lieu de `composer serve`, il faut faire pointer l'adresse `/assets/` vers `files/frontend/assets` (un `Alias` Apache).
- Le compte MySQL `root` du `.env.example` ne convient que pour le développement. En démonstration, il vaut mieux utiliser un compte dédié qui n'a de droits que sur `bts_web`.
