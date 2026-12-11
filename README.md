# RepairLab

Application web de gestion d'atelier partagé (fablab) : catalogue d'équipements, réservations avec gestion des créneaux prioritaires, suivi des incidents et tableau de bord technicien, interventions techniques (diagnostic, action, résultat de test).

## Règles métier retenues

| Règle | Type | Principe |
| --- | --- | --- |
| R1 — Réservation prioritaire | Contractuelle | Certains créneaux sont réservés aux ateliers encadrés. Depuis l'évolution `EV-MAT-01`, un adhérent sur un tel créneau est refusé (`403 ATELIER_PRIORITAIRE`) ; un technicien ou un administrateur obtient une réservation `CONFIRMEE` rattachée au créneau. Voir [documentation/evolution-EV-MAT-01.md](documentation/evolution-EV-MAT-01.md). |
| R3 — Panne bloquante | Contractuelle | Un incident bloquant actif interdit les nouvelles réservations (`409 PANNE_BLOQUANTE`) et marque « à vérifier » les réservations à venir (`a_verifier`). Un technicien traite ensuite chaque réservation marquée : maintien ou annulation. |
| R6 — Procédure d'un incident | Contractuelle | Cycle de vie strict `OUVERT → EN_COURS → RESOLU → CLOTURE`. Le seul retour arrière est la réouverture, avec motif obligatoire, tracée par un trigger. |
| R8 — Trois pannes en trente jours | Extension | Indicateur mémorisé (`EQUIPEMENT.controle_requis`), levé par un contrôle documenté (table `CONTROLE`). Colonne et table présentes en base ; règle pas encore implémentée. |
| R9 — Disponibilité expliquée | Extension | Statut précis avec la raison de disponibilité ou d'indisponibilité. Pas encore implémentée. |
| R10 — Validation qualité | Extension | Dossier d'intervention complet exigé avant la remise en service d'un équipement. Pas encore implémentée. |

## Technologies

* **Backend :** PHP 8.5 (compatible PHP 8.2+), Slim 4, Medoo
* **Base de données :** MySQL 5.7.24+ ou 8 (moteur `InnoDB`, encodage `utf8mb4`) ; vérifié le 11/12/2026 sur MySQL 5.7.24 (MAMP)
* **Frontend :** Templates PHP / HTML / CSS avec protection CSRF et échappement XSS
* **Tests & Qualité :** Composer (`composer test:db`)

## Structure du dépôt

Le code est séparé en deux dossiers :

* `files/backend/` — **le back** : configuration, routes, contrôleurs, règles métier, accès SQL, scripts de base de données et tests.
* `files/frontend/` — **le front** : les pages (gabarits PHP dans `templates/`, avec l'en-tête et le pied de page communs dans `templates/layout/`) et la feuille de style (`assets/css/app.css`). Le back rend ces pages ; il n'y a pas d'application JavaScript séparée.

Sauf mention contraire, les chemins ci-dessous sont relatifs à `files/backend/` ; `documentation/` est à la racine.

* `database/` — Scripts SQL à exécuter impérativement dans l'ordre numérique :
  * `01_schema.sql` : création des tables, clés étrangères et contraintes d'intégrité
  * `02_seed.sql` : jeu de données initial et comptes de démonstration
  * `03_procedures.sql` : procédure stockée `sp_creer_reservation` (contrôles de dates, d'équipement, de panne bloquante et de chevauchement, puis insertion)
  * `04_triggers.sql` : déclencheurs SQL (traçabilité automatique dans `HISTORIQUE_INCIDENT`)
  * `05_views.sql` : vues SQL exploitées par les repositories (`v_equipements_catalogue`, `v_incidents_suivi`)
* `src/` — Code applicatif PHP (`Controller`, `Service`, `Repository`, `Domain`, `Middleware`, `Http`, `Database`)
* `routes/` — Définition des routes web (`web.php`, `auth.php`) et de l'API JSON (`api.php`)
* `../frontend/templates/` — Gabarits PHP (le front) : `home.php` (catalogue), `equipement.php` (fiche), `login.php`, `mon-espace.php` (espace personnel), `espace.php` (tableau de bord technicien), `incident.php` (détail d'un incident)
* `tests/` — Scripts de vérification automatisés et tests de recette
* `documentation/` (racine) — Cahier des charges, contrat API, architecture, évolution, recette, déploiement, démonstration, rapport d'incident, MLD (voir « Preuves »)

## Installation et reconstruction de la base

Prérequis : PHP 8.2+ avec les extensions `pdo_mysql` et `mbstring`, Composer et un serveur MySQL (5.7.24+ ou 8.0+).

Les commandes suivantes se lancent depuis `files/backend/`. Copiez d'abord `.env.example` en `.env` et renseignez l'accès à la base.

1. **Installer les dépendances PHP** :

```bash
composer install
```

2. **Reconstruire la base de données neuve** : une seule commande crée la base indiquée dans `.env` (si elle n'existe pas), rejoue les 5 scripts SQL dans l'ordre, puis vérifie le résultat (11 tables, 2 vues, la procédure, les 2 triggers et le jeu d'essai) :

```bash
composer db:rebuild
```

Si la base contient déjà des tables, la commande refuse d'effacer son contenu sans confirmation : faites d'abord une sauvegarde, puis relancez avec `composer db:rebuild -- --yes`. L'option `--database=NOM` vise une autre base, par exemple une base de test. La commande fonctionne en PHP seul, sans le client `mysql`.

Sans Composer, on peut aussi importer les scripts à la main, dans l'ordre strict :

```bash
mysql -u <utilisateur> -p <nom_base> < database/01_schema.sql
mysql -u <utilisateur> -p <nom_base> < database/02_seed.sql
mysql -u <utilisateur> -p <nom_base> < database/03_procedures.sql
mysql -u <utilisateur> -p <nom_base> < database/04_triggers.sql
mysql -u <utilisateur> -p <nom_base> < database/05_views.sql
```

3. **Vérifier l'installation et lancer la suite de tests** :

```bash
composer test:db
```

4. **Démarrer le serveur de développement** (http://127.0.0.1:8080) :

```bash
composer serve
```

## Sauvegarde et restauration de la base

```bash
composer db:backup
composer db:restore -- database/backups/bts_web_AAAAMMJJ_HHMMSS.sql --yes
```

* `db:backup` enregistre toute la base avec `mysqldump` : tables, données, procédure, triggers et vues. Le fichier va dans `database/backups/`, qui est exclu de Git car il contient des données.
* `db:restore` recharge un fichier de sauvegarde avec le client `mysql`, puis fait les mêmes vérifications que `db:rebuild`. Il crée la base si besoin et exige `--yes` si elle contient déjà des tables. Avec `--database=AUTRE_BASE`, les références à la base d'origine (définitions des vues) sont remplacées : la restauration dans une base vierge a été testée le 11/12/2026 (compte rendu dans [documentation/deploiement.md](documentation/deploiement.md)).
* Les outils `mysqldump` et `mysql` sont cherchés dans la variable `MYSQL_BIN`, puis dans le `PATH`, puis dans les dossiers de MAMP (`C:\MAMP\bin\mysql\bin`). Le mot de passe leur est transmis par la variable `MYSQL_PWD`, jamais sur la ligne de commande.
* Une sauvegarde contient `DEFINER=root@localhost` pour les vues et les triggers. Pour la restaurer sur un autre serveur, il faut ce même compte, ou reconstruire avec `db:rebuild`.

## Comptes de démonstration

Comptes fictifs du jeu d'essai (`database/02_seed.sql`), créés par `composer db:rebuild`. Le mot de passe est le même pour tous et ne sert qu'à la démonstration.

| E-mail | Rôle | Mot de passe |
| --- | --- | --- |
| `alice.martin@fabrique.example` | Administrateur | `repairlab2026` |
| `karim.benali@fabrique.example` | Technicien | `repairlab2026` |
| `camille.durand@fabrique.example` | Adhérent | `repairlab2026` |
| `lucas.moreau@fabrique.example` | Adhérent | `repairlab2026` |
| `ines.petit@fabrique.example` | Adhérent | `repairlab2026` |
| `hugo.roux@fabrique.example` | Adhérent | `repairlab2026` |

## Pages et API

Les routes HTML et les routes `/api/...` appellent les mêmes services : une règle métier donne le même refus dans les deux canaux. Les formulaires HTML exigent un jeton CSRF (sinon 403) ; les écritures de l'API exigent `Content-Type: application/json`, et une création renvoie `201` avec l'en-tête `Location`. Le détail de l'API est dans [documentation/technique/contrat-api.md](documentation/technique/contrat-api.md).

### Pages Web
| Route | Accès | Description |
| --- | --- | --- |
| `GET /`, `GET /equipements` | Public | Catalogue public des équipements avec recherche et filtres, badge « Panne bloquante » |
| `GET /equipements/{id}` | Public | Fiche d'un équipement : créneaux déjà pris, formulaire de réservation, formulaire de signalement d'incident |
| `GET /login`, `POST /login`, `POST /logout` | Public / Connecté | Authentification et déconnexion |
| `GET /mon-espace` | Connecté | Espace personnel : réservations (avec mention « À vérifier (panne) ») et incidents |
| `GET /technicien` | Technicien / Admin | Tableau de bord technicien : demandes `DEMANDEE`, réservations à vérifier (R3), incidents actifs, machines hors service |
| `GET /incidents/{id}` | Connecté (auteur ou Tech/Admin) | Détail d'un incident, historique des états, actions technicien (transition, panne bloquante), interventions et leur dossier |

### Actions des formulaires HTML
| Méthode & Route | Accès | Description |
| --- | --- | --- |
| `POST /reservations` | Connecté | Création d'une réservation (R1, R3, chevauchements) |
| `POST /reservations/{id}/annuler` | Connecté (propriétaire ou Tech/Admin) | Annulation d'une réservation à venir |
| `POST /technicien/reservations/{id}/confirmer` | Technicien / Admin | Confirmation d'une demande (`DEMANDEE → CONFIRMEE`) |
| `POST /technicien/reservations/{id}/verification` | Technicien / Admin | Traitement R3 d'une réservation « à vérifier » : `MAINTENIR` ou `ANNULER` |
| `POST /incidents` | Connecté | Signalement d'un nouvel incident |
| `POST /incidents/{id}/transition` | Technicien / Admin | Changement d'état (avancement ou réouverture avec motif) |
| `POST /incidents/{id}/bloquant` | Technicien / Admin | Qualification ou levée du caractère bloquant (R3) |
| `POST /incidents/{id}/interventions` | Technicien / Admin | Ouverture d'une intervention (incident `OUVERT` ou `EN_COURS`), premier diagnostic facultatif |
| `POST /incidents/{id}/interventions/{iid}` | Technicien / Admin | Dossier de l'intervention : diagnostic, action effectuée, résultat de test |
| `POST /incidents/{id}/interventions/{iid}/terminer` | Technicien / Admin | Fin de l'intervention (diagnostic obligatoire) ; enregistre d'abord les champs envoyés |

### Endpoints API JSON
| Méthode & Route | Accès | Description |
| --- | --- | --- |
| `GET /api/health` | Public | Test de disponibilité (`{"status": "ok"}`) |
| `GET /api/equipment`, `GET /api/equipment/{id}` | Public | Catalogue et fiche d'un équipement |
| `GET /api/reservations` | Connecté | Réservations de l'utilisateur connecté |
| `POST /api/reservations` | Connecté | Création d'une réservation (R1, R3, chevauchements) |
| `POST /api/reservations/{id}/annuler` | Connecté (propriétaire ou Tech/Admin) | Annulation d'une réservation à venir |
| `POST /api/reservations/{id}/confirmer` | Technicien / Admin | Confirmation d'une demande (`DEMANDEE → CONFIRMEE`) |
| `POST /api/reservations/{id}/verification` | Technicien / Admin | Traitement R3 : `MAINTENIR` ou `ANNULER` |
| `GET /api/incidents/{id}` | Connecté (auteur ou Tech/Admin) | Incident, historique, actions possibles et interventions |
| `POST /api/incidents` | Connecté | Signalement d'un nouvel incident |
| `POST /api/incidents/{id}/transition` | Technicien / Admin | Changement d'état (R6) |
| `POST /api/incidents/{id}/bloquant` | Technicien / Admin | Qualification ou levée du caractère bloquant (R3) |
| `POST /api/incidents/{id}/interventions` | Technicien / Admin | Ouverture d'une intervention |
| `POST /api/incidents/{id}/interventions/{iid}` | Technicien / Admin | Mise à jour du dossier d'intervention |
| `POST /api/incidents/{id}/interventions/{iid}/terminer` | Technicien / Admin | Fin de l'intervention |

## Tests automatisés

La commande `composer test:db` exécute la batterie de tests d'intégration sur la base de données. Chaque script crée ses propres lignes, les supprime à la fin et affiche un bilan `PASS / FAIL` :
* **Catalogue** (`test_catalogue_filtres.php`) : recherche par mot-clé, catégorie, statut et visibilité publique ; bilan final.
* **Réservations & R1** (`test_reservation.php`) : créneau ordinaire, créneau prioritaire (`403 ATELIER_PRIORITAIRE` pour un adhérent, `CONFIRMEE` pour un technicien), chevauchement (`409 CRENEAU_OCCUPE`), dates invalides (`422`), annulation d'une réservation passée refusée.
* **Recette globale** (`test_recette_mardi.php`) : parcours adhérent et technicien.
* **Cycle de vie incidents & R6** (`test_r6_incidents.php`) : machine à états `INC-MAT-01`, triggers d'historique, motif obligatoire à la réouverture, qualification bloquante R3.
* **Confirmation technicien** (`test_confirmation_demande.php`) : contrôle des rôles, conflits de créneaux et statuts invalides.
* **Évolution EV-MAT-01** (`test_ev_mat_01.php`) : trois motifs de refus distincts, statuts HTTP et ordre des contrôles.
* **Marquage R3** (`test_r3_marquage.php`) : une panne bloquante marque « à vérifier » les réservations à venir (`DEMANDEE`/`CONFIRMEE`) ; le marquage n'est jamais effacé automatiquement.
* **Traitement R3** (`test_r3_traitement.php`) : maintien refusé pendant la panne (`409 PANNE_BLOQUANTE`), annulation possible, maintien après résolution, droits et décisions invalides.
* **CSRF des formulaires** (`test_csrf_formulaires.php`) : 403 sans jeton, avec un faux jeton ou un jeton vide sur tous les formulaires, aucune écriture en base ; parcours normal inchangé (303 puis GET).
* **Socle HTTP et objets SQL** (`test_socle_http.php`) : connexion, déconnexion, accès par URL directe, statuts API 400/401/403/404/415/422, `CALL sp_creer_reservation` (effet et refus), trigger sans effet quand le statut ne change pas.
* **Non-régression INC-MAT-01** (`test_inc_mat_01.php`) : clôture hors procédure refusée (adhérent, saut d'étape), base inchangée, parcours légitime tracé.
* **Interventions** (`test_interventions.php`) : ouverture réservée au personnel et à un incident actif, dossier (champ absent conservé, champ vide effacé, retours à la ligne CRLF), participants `PARTICIPER`, fin refusée sans diagnostic (`422 DIAGNOSTIC_REQUIS`), lecture seule après la fin, incident non résolu tant qu'une intervention est en cours (`422 INTERVENTIONS_EN_COURS`), vue `v_incidents_suivi`.

Les tests HTTP construisent la vraie application (`config/app.php`) et lui envoient des requêtes, sans serveur (`tests/http-app.php`). Résultat au 11/12/2026 : **173 PASS / 0 FAIL** (détail dans [documentation/recette.md](documentation/recette.md)).

La commande `composer test` lance un test sans base (`http-input.php`) sur la lecture du JSON.

## Sécurité

* **Protection SQL :** Requêtes préparées via Medoo et PDO (nettoyage systématique des variables de session SQL `@app_user_id` et `@motif_changement` après transaction).
* **Protection XSS :** Échappement systématique des données affichées dans les gabarits HTML.
* **Protection CSRF :** Jeton CSRF sur tous les formulaires HTML, vérifié à un seul endroit (middleware `CsrfGuard`) : jeton absent ou invalide → 403 et page d'erreur, sans appeler le contrôleur. Le canal JSON est choisi par l'adresse (`/api/...`), pas par l'en-tête `Accept`. Les écritures de l'API exigent `Content-Type: application/json` et une origine identique si l'en-tête `Origin` est présent.
* **Contrôle d'accès (RBAC) :** Vérification stricte des rôles (`ADHERENT`, `TECHNICIEN`, `ADMIN`) et de la propriété des ressources.

## Avancement du projet

| Module / Fonctionnalité | État |
| --- | --- |
| Conception (Cahier des charges, MCD/MLD, dictionnaire de données, maquettes) | Terminé |
| Base de données (Schéma, jeu d'essai, procédures, triggers, vues SQL `01` à `05`) | Terminé |
| Authentification, gestion des rôles et sécurité (CSRF, XSS, RBAC) | Terminé |
| Catalogue public, recherche, filtres et API JSON | Terminé |
| Réservations, créneaux prioritaires (R1), annulation et confirmation technicien | Terminé |
| Évolution `EV-MAT-01` (code, tests automatisés et documentation) | Terminé |
| Cycle de vie des incidents (`R6` / `INC-MAT-01`) et blocage des réservations (`R3`) | Terminé |
| Formulaire HTML de signalement d'incident | Terminé |
| Marquage `a_verifier` des réservations (R3) | Terminé |
| Traitement technicien des réservations à vérifier (R3) | Terminé |
| Badge « Panne bloquante » sur le catalogue et la fiche | Terminé |
| Gestion des interventions techniques (`INTERVENTION` / `PARTICIPER`) : diagnostic, action, résultat de test, état | Terminé |
| Recette, démonstration, déploiement, rapport d'incident INC-MAT-01, MLD textuel | Terminé |
| Extensions (`R8`, `R9`, `R10`) | Non réalisées |

## Limites connues

* **Extensions R8, R9 et R10 non réalisées.** Les colonnes et tables prévues existent (`controle_requis`, `CONTROLE`, `MAINTENANCE`) mais aucune règle ne les utilise. Conséquence : un technicien peut clôturer un incident sans intervention ni diagnostic (le dossier complet relève de R10) ; voir le [rapport d'incident](documentation/rapport-incident.md).
* **Pas d'écran d'administration** (UC12) : comptes et inventaire se gèrent par les scripts SQL ; l'administrateur a les droits d'un technicien.
* **Dates du jeu d'essai calculées à l'import** : `02_seed.sql` place les réservations, créneaux et incidents par rapport au jour où la base est reconstruite (`CURDATE()`). Relancer `composer db:rebuild` le jour d'une démonstration.
* **Base testée :** MySQL 5.7.24 (MAMP), le 11/12/2026. Sur MySQL 5.7, les contraintes `CHECK` sont ignorées (appliquées à partir de MySQL 8.0.16) : les valeurs sont garanties par l'application.
* **Pas de route `GET /api/reservations/{id}`** : l'en-tête `Location` renvoyé après une création de réservation désigne une adresse qui répond 404.
* **Serveur intégré et variables d'environnement :** `DB_NAME=... composer serve` est ignoré (la base du `.env` est utilisée) ; voir [documentation/deploiement.md](documentation/deploiement.md).
* **Application non déployée** sur un serveur public : démonstration en local.

## Preuves

| Livrable | Document |
| --- | --- |
| Cahier des charges | [documentation/cahier-des-charges.md](documentation/cahier-des-charges.md) |
| Choix des règles | [documentation/choix-regles.md](documentation/choix-regles.md) |
| Cas d'usage | [documentation/technique/cas-d-usage.md](documentation/technique/cas-d-usage.md) |
| Modèle de données (MCD, MLD, diagramme) | [MCD (image)](documentation/MCD.png) ; [documentation/mld.md](documentation/mld.md) ; source Looping : `documentation/Looping1.lo1` |
| Maquettes | `documentation/Maquettes RepairLab - La Fabrique Commune.pdf` |
| Architecture | [documentation/technique/architecture-mvc.md](documentation/technique/architecture-mvc.md) |
| Contrat API | [documentation/technique/contrat-api.md](documentation/technique/contrat-api.md) |
| Évolution EV-MAT-01 | [documentation/evolution-EV-MAT-01.md](documentation/evolution-EV-MAT-01.md) |
| Rapport d'incident INC-MAT-01 | [documentation/rapport-incident.md](documentation/rapport-incident.md) |
| Recette (tests et résultats) | [documentation/recette.md](documentation/recette.md) ; tests dans `files/backend/tests/` |
| Déploiement, sauvegarde et test de restauration | [documentation/deploiement.md](documentation/deploiement.md) |
| Scénario de démonstration | [documentation/demonstration.md](documentation/demonstration.md) |
| Scripts SQL (schéma, jeu d'essai, procédure, triggers, vues) | `files/backend/database/01_schema.sql` à `05_views.sql` |

## Auteur

Projet BTS RepairLab - Debaisieux Matthieu
