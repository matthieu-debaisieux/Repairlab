# Déploiement — RepairLab

Version du 11 décembre 2026. Les commandes se lancent depuis `files/backend/`, sauf mention contraire.

> **État réel :** l'application n'est pas déployée sur un serveur public. L'environnement démontrable est un poste local (PHP intégré + MySQL de MAMP). La partie « production » ci-dessous décrit la procédure prévue ; elle n'a pas été exécutée sur un hébergement.

## 1. Prérequis

| Élément | Version | Remarque |
|---|---|---|
| PHP | 8.2 ou plus (développé avec PHP 8.5) | extensions `pdo_mysql` et `mbstring` |
| Composer | 2.x | installe Slim 4, Medoo, phpdotenv |
| MySQL | 5.7.24 ou plus | vérifié le 11/12/2026 sur **MySQL 5.7.24 (MAMP)** ; moteur InnoDB, `utf8mb4` |
| Clients `mysql` et `mysqldump` | ceux du serveur MySQL | seulement pour `db:backup` et `db:restore` ; cherchés dans `MYSQL_BIN`, le `PATH`, puis `C:\MAMP\bin\mysql\bin` |
| Serveur web (production) | Apache 2.4 avec `mod_rewrite` | racine web = `files/backend/public/` |

## 2. Variables d'environnement

Elles sont lues dans `files/backend/.env` (copie de `.env.example`) ou dans l'environnement réel, qui a priorité **à condition que PHP le voie dans `$_SERVER` ou `$_ENV`**. **`.env` n'est jamais versionné** (exclu par `.gitignore`).

- En ligne de commande (tests, `bin/db.php`), une variable du terminal est prise en compte : `DB_NAME=bts_test composer test:db`.
- Avec Apache, déclarer les variables par `SetEnv` (elles arrivent dans `$_SERVER`).
- Avec le serveur intégré (`composer serve`), une variable du terminal est **ignorée** si `variables_order` ne contient pas `E` (valeur par défaut du php.ini : `GPCS`) : la base du `.env` est utilisée. Constaté le 11/12/2026 pendant l'incident INC-MAT-01. Pour viser une autre base : `DB_NAME=bts_test php -d variables_order=EGPCS -S 127.0.0.1:8080 -t public public/router.php`.

| Variable | Rôle | Développement | Production |
|---|---|---|---|
| `APP_ENV` | Environnement | `dev` | `prod` (les scripts de test refusent alors de s'exécuter) |
| `APP_DEBUG` | Détail des erreurs dans les pages | `true` possible en local, `false` conseillé | **`false` obligatoire** : sinon une erreur affiche des détails techniques |
| `DB_TYPE` | Pilote Medoo | `mysql` | `mysql` |
| `DB_HOST`, `DB_PORT` | Serveur MySQL | `127.0.0.1`, `3306` | selon l'hébergeur |
| `DB_NAME` | Base | `bts_web` | base dédiée, par ex. `repairlab` |
| `DB_USER`, `DB_PASSWORD` | Compte MySQL | `root` local accepté | **compte dédié**, mot de passe fort fourni par l'environnement |
| `DB_CHARSET` | Encodage | `utf8mb4` | `utf8mb4` |
| `MYSQL_BIN` | Dossier des outils `mysql`/`mysqldump` (facultatif) | ex. `C:\MAMP\bin\mysql\bin` | selon le serveur |

### Compte MySQL dédié (production)

L'application lit et écrit les données, appelle la procédure et déclenche les triggers. Elle n'a pas besoin de créer des tables. Exemple (le mot de passe est à choisir et à garder hors de Git) :

```sql
CREATE USER 'repairlab_app'@'localhost' IDENTIFIED BY '<mot de passe fort>';
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON repairlab.* TO 'repairlab_app'@'localhost';
```

La création de la base (`db:rebuild`) et la restauration se font avec un compte d'administration MySQL, pas avec ce compte.

## 3. Installation

```bash
git clone <url du dépôt> repairlab
cd repairlab/files/backend
composer install            # en production : composer install --no-dev --optimize-autoloader
cp .env.example .env        # puis renseigner les variables du §2
```

## 4. Création de la base et import initial

```bash
composer db:rebuild
```

La commande crée la base de `DB_NAME` si besoin, rejoue dans l'ordre `database/01_schema.sql` → `05_views.sql` (tables, jeu d'essai, procédure, triggers, vues), puis vérifie : 11 tables, 2 vues, la procédure `sp_creer_reservation`, 2 triggers, des lignes dans le jeu d'essai, et des vues qui ne lisent que leur propre base. Si la base contient déjà des tables, elle refuse sans `--yes`. `--database=NOM` vise une autre base.

En production, ne pas charger le jeu d'essai de démonstration une fois le service ouvert : rejouer seulement `01`, `03`, `04` et `05` à la main, puis créer les vrais comptes.

## 5. Lancement

**Développement** (serveur intégré de PHP, http://127.0.0.1:8080) :

```bash
composer serve
```

`public/router.php` sert aussi la feuille de style depuis `files/frontend/assets/`.

**Production (Apache)** : la racine du site pointe sur `files/backend/public/` ; `public/.htaccess` envoie toutes les adresses vers `index.php`. Le routeur PHP intégré n'est pas utilisé : il faut publier les fichiers du front, par exemple :

```apache
DocumentRoot /var/www/repairlab/files/backend/public
Alias /assets /var/www/repairlab/files/frontend/assets
<Directory /var/www/repairlab/files/backend/public>
    AllowOverride All
    Require all granted
</Directory>
```

Servir le site en HTTPS : le cookie de session passe alors en `secure` automatiquement (`src/Http/Session.php`).

**Vérification après lancement** : `GET /api/health` doit répondre `200 {"status":"ok"}`, puis le catalogue `/` s'affiche.

## 6. Procédure de mise à jour

1. Sauvegarder la base : `composer db:backup`.
2. Récupérer la version : `git fetch --tags && git checkout v1.x.y`.
3. Mettre à jour les dépendances : `composer install --no-dev --optimize-autoloader`.
4. Appliquer les changements de base s'il y en a (scripts SQL fournis avec la version). Il n'y a pas d'outil de migration : `db:rebuild` recrée tout et **efface les données**, il ne sert pas pour une mise à jour en production.
5. Vérifier : `GET /api/health`, connexion d'un compte, catalogue.
6. En cas de problème : revenir au tag précédent et restaurer la sauvegarde (§8).

## 7. Procédure de sauvegarde

```bash
composer db:backup
```

`mysqldump` écrit toute la base (tables, données, procédure, triggers, vues) dans `database/backups/NOM_AAAAMMJJ_HHMMSS.sql`. Ce dossier est exclu de Git : une sauvegarde contient des données. Le mot de passe est transmis par la variable `MYSQL_PWD`, jamais sur la ligne de commande. Copier les sauvegardes hors du serveur.

## 8. Procédure de restauration

```bash
composer db:restore -- database/backups/<fichier>.sql --yes
composer db:restore -- database/backups/<fichier>.sql --database=bts_restore   # dans une autre base
```

La base est créée si besoin ; `--yes` est exigé si elle contient déjà des tables. Après le chargement, les mêmes vérifications que `db:rebuild` sont faites.

Restaurée sous un autre nom que la base d'origine, la sauvegarde est adaptée automatiquement : `mysqldump` (MySQL 5.7) écrit le nom de la base d'origine dans la définition des vues, et ce nom est remplacé avant le chargement (correction du 11/12/2026, voir §9). Les vues et triggers gardent `DEFINER=root@localhost` : sur un autre serveur, ce compte doit exister, sinon reconstruire avec `db:rebuild`.

## 9. Compte rendu du test de sauvegarde / restauration

**Date :** 11 décembre 2026. **Poste :** Windows 11, PHP 8.5.11, MySQL 5.7.24 (MAMP). **Base source :** `bts_web`. **Base cible :** `bts_restore`, absente avant le test.

### Premier essai (09 h 45) : défaut trouvé

| Étape | Commande | Résultat |
|---|---|---|
| 1. Sauvegarde | `composer db:backup` | `bts_web_20261211_084559.sql` (29 Ko) écrit dans `database/backups/` |
| 2. Restauration dans une base vierge | `composer db:restore -- database/backups/bts_web_20261211_084559.sql --database=bts_restore` | « Base restaurée et vérifiée » : 11 tables, 2 vues, 1 procédure, 2 triggers, jeu d'essai présent |
| 3. Tests sur la base restaurée | `DB_NAME=bts_restore composer test:db` | **Échec** : catalogue 3 PASS / 9 FAIL |

Cause : dans le fichier de sauvegarde, la définition des vues contient `` `bts_web`.`equipement` ``, `` `bts_web`.`incident` ``, etc. Restaurées dans `bts_restore`, les vues lisaient donc toujours les tables de `bts_web`. Le contrôle « 2 vues présentes » ne le voyait pas.

Correction (commit `afbb21f`) : `db:restore` lit le nom de la base d'origine dans l'en-tête du fichier et le remplace par la base cible quand elles diffèrent ; la vérification contrôle maintenant que les vues ne lisent que leur propre base.

### Second essai (09 h 48) : réussi

| Étape | Commande | Résultat |
|---|---|---|
| 0. Base vierge | `DROP DATABASE bts_restore` | la base cible n'existe plus |
| 1. Restauration | `composer db:restore -- database/backups/bts_web_20261211_084559.sql --database=bts_restore` | « références à bts_web remplacées » ; 11 tables, 2 vues, procédure, 2 triggers, « Vues limitées à la base bts_restore », jeu d'essai : 6 utilisateurs, 6 équipements, 5 réservations, 2 incidents, 2 interventions ; « Base restaurée et vérifiée » |
| 2. Tests sur la base restaurée | `DB_NAME=bts_restore composer test:db` | **135 PASS / 0 FAIL** sur les 10 scripts (catalogue 12, réservations 15, recette 8, R6 17, confirmation 5, EV-MAT-01 13, R3 marquage 12, R3 traitement 16, interventions 21, CSRF 16) |

Contrôle complémentaire : `composer db:rebuild -- --database=bts_rebuild_tmp` sur une base neuve affiche aussi « Vues limitées à la base » et « reconstruite et vérifiée » ; la base temporaire a ensuite été supprimée.

**Conclusion :** la sauvegarde complète se restaure dans une base vierge et l'application y fonctionne (suite de tests verte). La sauvegarde utilisée n'est pas dans Git (`database/backups/` est ignoré).
