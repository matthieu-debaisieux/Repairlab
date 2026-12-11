# Scénario de démonstration personnelle

**Sujet :** RepairLab — La Fabrique Commune (FabLab associatif)
**Étudiant :** Matthieu Debaisieux
**Trois règles contractuelles :** R1 (réservation prioritaire), R3 (panne bloquante), R6 (procédure d'un incident)

Durée prévue : **6 min 30**, marge de 30 s (limite : 7 min). Trois refus sont montrés : `ATELIER_PRIORITAIRE` (R1), `PANNE_BLOQUANTE` (R3) et `TRANSITION_INTERDITE` / 403 (R6).

## Avant de commencer (5 minutes avant, hors chrono)

```bash
cd files/backend
composer db:rebuild -- --yes      # jeu d'essai neuf : ses dates sont calculées à partir du jour de l'import
composer serve                    # http://127.0.0.1:8080
```

Ouvrir deux fenêtres de navigateur (une normale, une privée) pour avoir deux comptes connectés en même temps, et un terminal dans `files/backend/`. Noter la date **J+5** (jour de l'import + 5) : c'est le jour du créneau prioritaire du jeu d'essai.

Les comportements de ce scénario ont été vérifiés le 11/12/2026 sur un jeu d'essai neuf (base de test `bts_inc`) : refus 403 de Camille sur J+5 20 h 00–20 h 30, réservation `CONFIRMEE` de Karim sur le même créneau, Camille acceptée sur J+5 10 h 00–11 h 00, refus 409 sur la Bambu, maintien de la réservation 5 refusé (409).

## Démo de 5–7 minutes

### 1. Client / besoin (40 secondes)
La Fabrique Commune partage imprimantes 3D, découpeuse laser et postes de soudure. Problème : des machines en panne ou déjà prises sont réservées par erreur, et l'accueil reçoit des appels. Promesse : « une machine en panne ou déjà réservée ne peut pas être utilisée par erreur ». Montrer le catalogue public `/` (recherche « laser », badge « Panne bloquante » sur la Bambu).

### 2. Maquette / architecture / MCD-MLD (50 secondes)
- Maquettes : `documentation/Maquettes RepairLab - La Fabrique Commune.pdf` (un écran).
- Architecture : Slim 4, contrôleur → service → repository (Medoo) ; le front en gabarits PHP ; HTML et API appellent le même service ([architecture-mvc.md](technique/architecture-mvc.md)).
- Données : MCD ([MCD.png](MCD.png)) puis [mld.md](mld.md) (11 tables) ; objets SQL : vues `v_equipements_catalogue` et `v_incidents_suivi`, procédure `sp_creer_reservation`, triggers d'historique des incidents.

### 3. Parcours fonctionnel (1 minute)
Fenêtre 1 : connexion **Camille Durand** (adhérente). Fiche de l'imprimante **Prusa MK4** : réserver **J+5 de 10 h 00 à 11 h 00** → « Réservation confirmée », visible dans « Mon espace ». Signaler un incident sur la **découpeuse laser** (« Le laser ne s'allume plus ») → page de l'incident, état `OUVERT`.

### 4. Règle contractuelle A — R1 succès / refus (30 secondes)
- Camille, Prusa, **J+5 de 20 h 00 à 20 h 30** (créneau « Atelier initiation à l'impression 3D », 17 h 30–20 h 30) → **refus** : « Ce créneau est réservé à un atelier encadré… » (`403 ATELIER_PRIORITAIRE` côté API).
- Fenêtre 2 : **Karim Benali** (technicien), même créneau → réservation **`CONFIRMEE`**, rattachée à l'atelier.

### 5. Règle contractuelle B — R3 succès / refus (30 secondes)
- Camille, imprimante **Bambu P1S** (incident 2 « Buse bouchée », bloquant, `EN_COURS`), n'importe quel créneau → **refus** : « Cette machine est en panne et indisponible pour le moment. » (`409 PANNE_BLOQUANTE`).
- « Mon espace » de Camille : sa réservation existante sur la Bambu est conservée, marquée **« À vérifier (panne) »**. Karim, tableau de bord technicien : la réservation est listée ; « Maintenir » est refusé tant que la panne dure (seule l'annulation est possible).

### 6. Règle contractuelle C — R6 succès / refus (30 secondes)
- Karim ouvre l'incident de la découpeuse créé au point 3 : le menu « Changer l'état » ne propose que **`EN_COURS`** → valider : l'historique affiche `OUVERT → EN_COURS` avec son nom.
- Refus : dans le terminal, `php tests/test_inc_mat_01.php` → un adhérent qui tente de clôturer reçoit **403** (formulaire et API) ; un technicien qui saute une étape reçoit **`403 TRANSITION_INTERDITE`** ; la base n'est pas modifiée (17 PASS).

### 7. API / HTTP / sécurité (1 minute)
- `GET /api/equipment/2` dans le navigateur : `a_panne_bloquante: 1`, même information que la fiche HTML.
- Même règle, deux canaux : le refus R1 vu au point 4 existe en JSON avec le même code (`ATELIER_PRIORITAIRE`, voir [contrat-api.md](technique/contrat-api.md)) ; une création renvoie `201` et l'en-tête `Location`.
- Sécurité : `php tests/test_csrf_formulaires.php` → formulaire sans jeton ou avec un faux jeton = **403**, rien d'écrit en base ; rôles vérifiés côté serveur (Camille sur `/technicien` → 403) ; mots de passe hachés (bcrypt), requêtes préparées, secrets dans `.env` hors Git.

### 8. Évolution / incident et tests (1 minute)
- Évolution **EV-MAT-01** (mercredi) : trois motifs de refus stables et distincts (`ATELIER_PRIORITAIRE` 403, `PANNE_BLOQUANTE` 409, `CRENEAU_OCCUPE` 409), déjà vus aux points 4 et 5 ; tests `test_ev_mat_01.php` ([evolution-EV-MAT-01.md](evolution-EV-MAT-01.md)).
- Incident **INC-MAT-01** (jeudi) : « clôture sans procédure » → reproduit avec `curl` sur une base de test : **non reproduit, protections vérifiées** ; test de non-régression conservé ; limite honnête : clôturer sans intervention reste permis tant que R10 n'est pas faite ([rapport-incident.md](rapport-incident.md)).
- `composer test:db` : **173 PASS / 0 FAIL** au 11/12/2026 ([recette.md](recette.md)).

### 9. Déploiement / limites (30 secondes)
- Installation en trois commandes (`composer install`, `db:rebuild`, `serve`) ; sauvegarde testée par restauration dans une base vierge, avec un défaut trouvé et corrigé ([deploiement.md](deploiement.md)).
- Limites : R8, R9, R10 non faites ; pas d'écran d'administration ; application non déployée sur un serveur public. Perspective : R10 en premier.

## Préparation des données

| Étape | Compte de démonstration | Données nécessaires (jeu d'essai `02_seed.sql`) | Résultat attendu |
|---|---|---|---|
| 1 | Visiteur | Équipements visibles ; Bambu avec incident bloquant | Catalogue, badge « Panne bloquante » |
| 3 | Camille Durand (adhérente) | Prusa MK4 (id 1), créneau ordinaire J+5 10 h–11 h | Réservation `CONFIRMEE` |
| 3 | Camille Durand | Découpeuse laser (id 3) | Incident `OUVERT` créé |
| 4 | Camille puis Karim Benali (technicien) | Créneau prioritaire id 1 sur la Prusa, J+5 17 h 30–20 h 30 ; utiliser 20 h 00–20 h 30 (la demande `DEMANDEE` du jeu d'essai occupe 18 h–20 h) | Camille : refus 403 ; Karim : `CONFIRMEE` |
| 5 | Camille puis Karim | Bambu P1S (id 2), incident 2 bloquant `EN_COURS`, réservation 5 de Camille marquée « à vérifier » (J+3) | Refus 409 ; « À vérifier (panne) » ; maintien refusé |
| 6 | Karim | Incident de la découpeuse créé à l'étape 3 | `OUVERT → EN_COURS` tracé ; refus montrés par le test |

Mot de passe de tous les comptes de démonstration (fictifs) : `repairlab2026`.

## Preuves
- Maquettes : `documentation/Maquettes RepairLab - La Fabrique Commune.pdf`
- Modélisation : [MCD.png](MCD.png) ; [mld.md](mld.md) ; source Looping `documentation/Looping1.lo1`
- API : [contrat-api.md](technique/contrat-api.md)
- Tests : [recette.md](recette.md), `files/backend/tests/`
- Git/issue : historique des commits ; issue d'évolution EV-MAT-01 et issue de suivi INC-MAT-01 sur GitHub
- Maintenance : [evolution-EV-MAT-01.md](evolution-EV-MAT-01.md), [rapport-incident.md](rapport-incident.md)
- URL / release : pas d'URL publique ; release `v1.0.0` sur GitHub

## Plan de secours
Si le serveur local ne démarre pas : montrer la sortie de `composer test:db` (173 PASS), la recette et le rapport d'incident (requêtes et réponses HTTP réelles). Si MySQL ne démarre pas : lancer MAMP, puis `composer db:rebuild -- --yes`. Si l'affichage d'une étape ne correspond pas, rejouer `tests/inc-mat-01-curl.sh` sur une base de test.
