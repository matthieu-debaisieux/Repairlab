# Rapport de recette — RepairLab

**Projet :** RepairLab (La Fabrique Commune) — Matthieu Debaisieux
**Version :** commits `9a8dd9b` puis `d081915` (branche `main`), avant le tag `v1.0.0`
**Date :** 11 décembre 2026, exécution vers 09 h 50
**Environnement :** Windows 11, PHP 8.5.11, MySQL 5.7.24 (MAMP), base `bts_web` (jeu d'essai de `02_seed.sql`), puis base `bts_restore` restaurée depuis une sauvegarde

## Comment rejouer

```bash
cd files/backend
composer db:rebuild -- --yes   # base neuve + jeu d'essai
composer test:db               # 12 scripts, bilan PASS / FAIL par script
composer test                  # contrat JsonInput, sans base
```

**Résultat de l'exécution du 11/12/2026 : 173 PASS / 0 FAIL** (catalogue 12, réservations 15, recette 8, R6 17, confirmation 5, EV-MAT-01 13, R3 marquage 12, R3 traitement 16, interventions 21, CSRF 16, socle 21, INC-MAT-01 17) ; `composer test` : « Contrat JsonInput : 4 scénarios verts ». La même suite a donné 135 PASS / 0 FAIL sur une base restaurée depuis une sauvegarde (avant l'ajout de `test_socle_http.php` et `test_inc_mat_01.php`, voir [deploiement.md](deploiement.md#9-compte-rendu-du-test-de-sauvegarde--restauration)).

Chaque ligne ci-dessous renvoie au script de `files/backend/tests/` et au libellé exact affiché par le test. Le statut ✅ vient de cette exécution.

Comptes du jeu d'essai : Camille Durand (id 3, adhérent), Karim Benali (id 2, technicien), Inès Petit (id 5, adhérente, autrice de l'incident 2). Les tests créent leurs propres lignes à des dates relatives (J+30 et plus) et les suppriment à la fin.

## Règles contractuelles

| ID | Règle | Précondition | Action | Attendu | Obtenu (test → libellé) | Statut |
|---|---|---|---|---|---|---|
| T01 | R1 positif | Créneau ordinaire | Adhérent réserve | `CONFIRMEE` | `test_reservation.php` → « Créneau ordinaire, adhérent -> CONFIRMEE » | ✅ |
| T02 | R1 refus | Créneau prioritaire (atelier) | Adhérent réserve | `403 ATELIER_PRIORITAIRE`, rien en base | `test_reservation.php` → « Créneau prioritaire, adhérent -> ATELIER_PRIORITAIRE 403 » et « aucune réservation créée » ; `test_ev_mat_01.php` → « Contrat ATELIER_PRIORITAIRE : HTTP 403 » | ✅ |
| T03 | R1 positif | Même créneau prioritaire | Technicien réserve | `CONFIRMEE`, rattachée au créneau | `test_reservation.php` → « Créneau prioritaire, technicien -> CONFIRMEE » et « Affectation à l'atelier : id_creneau renseigné » ; `test_recette_mardi.php` → « R1 créneau prioritaire TECHNICIEN -> CONFIRMEE » | ✅ |
| T04 | R1 limite | Créneau prioritaire **et** panne bloquante | Adhérent réserve | Motif des droits d'abord : `ATELIER_PRIORITAIRE` | `test_ev_mat_01.php` → « Panne ET atelier, adhérent -> ATELIER_PRIORITAIRE (droits d'abord) » | ✅ |
| T05 | R1 (ancien flux) | Demande `DEMANDEE` existante | Adhérent puis technicien confirment | Adhérent 403, technicien → `CONFIRMEE` | `test_confirmation_demande.php` → « Refus pour ADHERENT -> ACCES_REFUSE 403 », « Confirmation par TECHNICIEN -> CONFIRMEE » | ✅ |
| T06 | R3 refus | Incident bloquant actif | Adhérent réserve | `409 PANNE_BLOQUANTE`, rien en base | `test_ev_mat_01.php` → « Panne bloquante, adhérent -> PANNE_BLOQUANTE 409 », « aucune réservation créée » | ✅ |
| T07 | R3 refus | Incident bloquant actif | Technicien réserve | Refusé aussi | `test_ev_mat_01.php` → « Panne bloquante, technicien -> PANNE_BLOQUANTE aussi » | ✅ |
| T08 | R3 effet | Réservations à venir sur la machine | Technicien qualifie l'incident bloquant | Réservations conservées, marquées `a_verifier` | `test_r3_marquage.php` → « Qualification bloquante : 2 réservation(s) marquée(s) », « Réservation CONFIRMEE à venir marquée » | ✅ |
| T09 | R3 limite | Réservation passée ou annulée ; incident non bloquant | Qualification | Non marquées ; aucun marquage si non bloquant | `test_r3_marquage.php` → « Réservation passée non marquée », « Réservation ANNULEE non marquée », « Incident non bloquant : aucune réservation marquée » | ✅ |
| T10 | R3 positif | Incident résolu | Réserver à nouveau | Réservation possible ; marquage conservé | `test_ev_mat_01.php` → « Incident résolu : la réservation redevient possible » ; `test_r3_marquage.php` → « Résolution : le marquage n'est pas effacé » | ✅ |
| T11 | R3 traitement | Réservation marquée, panne active | Technicien « maintenir » | `409 PANNE_BLOQUANTE`, marquage conservé | `test_r3_traitement.php` → « Maintien pendant la panne -> PANNE_BLOQUANTE 409 », « Maintien refusé : marquage conservé » | ✅ |
| T12 | R3 traitement | Réservation marquée | Technicien « annuler » ; après résolution « maintenir » | `ANNULEE` (trace conservée) ; maintien → marquage retiré | `test_r3_traitement.php` → « Annulation pendant la panne -> ANNULEE », « Maintien après résolution : marquage retiré, statut inchangé » | ✅ |
| T13 | R6 positif | Incident `OUVERT` | Technicien : `EN_COURS` → `RESOLU` → `CLOTURE` | Transitions acceptées, tracées | `test_r6_incidents.php` → « Transition OUVERT -> EN_COURS », « … -> RESOLU », « … -> CLOTURE », « Historique complet tracé (5 entrées) » | ✅ |
| T14 | R6 refus | Incident `OUVERT` | Technicien saute à `CLOTURE` | `403 TRANSITION_INTERDITE`, état inchangé en base | `test_r6_incidents.php` → « INC-MAT-01 : Saut OUVERT -> CLOTURE refusé (TRANSITION_INTERDITE / 403) », « État resté OUVERT en base » | ✅ |
| T15 | R6 refus (rôle) | Incident actif | Adhérent change l'état (service, HTTP, API) | 403, état inchangé | `test_r6_incidents.php` → « Transition par ADHERENT refusée (ACCES_REFUSE / 403) » ; `test_socle_http.php` → « Adhérent POST /incidents/{id}/transition avec jeton valide -> 403, état inchangé », « API transition par un adhérent -> 403 FORBIDDEN » | ✅ |
| T16 | R6 limite | Incident `CLOTURE` | Réouverture sans motif, puis avec motif | `422 MOTIF_REQUIS`, puis `OUVERT` | `test_r6_incidents.php` → « Réouverture sans motif refusée (MOTIF_REQUIS / 422) », « Réouverture avec motif -> OUVERT » | ✅ |
| T17 | R6 limite | Intervention encore `EN_COURS` | Passer l'incident à `RESOLU` | `422 INTERVENTIONS_EN_COURS` | `test_interventions.php` → « RESOLU avec une intervention en cours -> INTERVENTIONS_EN_COURS 422 » | ✅ |

## Socle et sécurité

| ID | Fonction | Précondition | Action | Attendu | Obtenu (test → libellé) | Statut |
|---|---|---|---|---|---|---|
| T20 | Connexion | Compte du jeu d'essai | Mauvais mot de passe | 401, pas de session | `test_socle_http.php` → « Connexion avec un mauvais mot de passe -> 401, pas de session » | ✅ |
| T21 | Connexion | Compte adhérent | Bon mot de passe | 303 `/mon-espace`, rôle en session | `test_socle_http.php` → « Connexion adhérent valide -> 303 /mon-espace, rôle ADHERENT en session » | ✅ |
| T22 | Déconnexion | Connecté | `POST /logout` avec jeton | 303 `/login` | `test_socle_http.php` → « Déconnexion -> 303 /login » | ✅ |
| T23 | Rôles / URL directe | Adhérent connecté | `GET /technicien` | 403 | `test_socle_http.php` → « Adhérent sur /technicien par URL directe -> 403 » | ✅ |
| T24 | URL directe | Adhérent, incident d'un autre | `GET /incidents/2` ; `GET /api/incidents/2` | HTML : 303 vers `/mon-espace` ; API : `403 ACCES_REFUSE` | `test_socle_http.php` → « Adhérent sur l'incident d'un autre (HTML) -> 303 vers /mon-espace », « API GET incident d'un autre -> 403 ACCES_REFUSE » | ✅ |
| T25 | URL directe | Anonyme | `GET /mon-espace` | 303 `/login` | `test_socle_http.php` → « Anonyme sur /mon-espace -> 303 /login » | ✅ |
| T26 | Rôles (service) | Adhérent | Ouvrir une intervention, qualifier bloquant | 403 | `test_interventions.php` → « Ouverture par un adhérent -> ACCES_REFUSE 403 » ; `test_r6_incidents.php` → « R3 : Qualification bloquante refusée à ADHERENT » | ✅ |
| T27 | CSRF | Adhérent connecté | `POST /reservations` sans jeton / faux / vide | 403 + page d'erreur | `test_csrf_formulaires.php` → « sans jeton -> 403 + page d'erreur », « avec un faux jeton -> 403 », « avec un jeton vide -> 403 » | ✅ |
| T28 | CSRF | Refus précédents | Compter les lignes | Aucune écriture | `test_csrf_formulaires.php` → « Refus CSRF : aucune réservation écrite en base », « aucun incident écrit en base », « incident toujours OUVERT, historique inchangé » | ✅ |
| T29 | CSRF | Jeton valide | `POST /reservations` | 303 puis `GET /mon-espace` 200 | `test_csrf_formulaires.php` → « avec jeton valide -> 303 Location /mon-espace », « GET /mon-espace après la redirection -> 200 » | ✅ |
| T30 | CSRF | Autres formulaires | Annuler, transition, intervention, login, logout sans jeton | 403 | `test_csrf_formulaires.php` (5 libellés « … sans jeton -> 403 » / « faux jeton -> 403 ») | ✅ |
| T31 | API 400 | Adhérent | `POST /api/reservations` JSON mal formé | 400 | `test_socle_http.php` → « API POST JSON mal formé -> 400 » ; `http-input.php` (`composer test`) | ✅ |
| T32 | API 401 | Anonyme | `GET /api/reservations` | `401 UNAUTHENTICATED` | `test_socle_http.php` → « Anonyme API GET /api/reservations -> 401 UNAUTHENTICATED » | ✅ |
| T33 | API 403 | Adhérent | `POST /api/incidents/2/transition` | `403 FORBIDDEN` | `test_socle_http.php` → « API transition par un adhérent -> 403 FORBIDDEN » | ✅ |
| T34 | API 404 | — | `GET /api/incidents/999999`, `GET /api/equipment/999999` | 404 | `test_socle_http.php` → « API GET incident inconnu -> 404 INCIDENT_INTROUVABLE », « API GET équipement inconnu -> 404 EQUIPMENT_NOT_FOUND » | ✅ |
| T35 | API 415 | Adhérent | `POST /api/reservations` en `text/plain` | 415 | `test_socle_http.php` → « API POST en text/plain -> 415 » | ✅ |
| T36 | API 422 | Adhérent | Dates illisibles ; dates incohérentes | `422 VALIDATION_ERROR` ; `422 DATES_INVALIDES` | `test_socle_http.php` → « API POST dates illisibles -> 422 VALIDATION_ERROR » ; `test_reservation.php` → « Fin avant début -> DATES_INVALIDES 422 » | ✅ |
| T37 | API 201 | Adhérent | `POST /api/reservations`, `POST /api/incidents` | 201 + `Location` | `test_reservation.php`, `test_r6_incidents.php` → « API POST … -> Location … », « GET sur l'adresse Location -> 200 » | ✅ |
| T38 | Catalogue | — | Filtres, recherche, aucun résultat | Résultats filtrés ; `[]` | `test_catalogue_filtres.php` (Tests 1 à 8) ; `test_socle_http.php` → « API GET catalogue sans résultat -> 200 et tableau vide » | ✅ |
| T39 | Invariant | Réservation existante | Chevauchement ; créneau adjacent | `409 CRENEAU_OCCUPE` ; adjacent accepté | `test_reservation.php` → « Chevauchement -> CRENEAU_OCCUPE 409 », « Créneau adjacent -> CONFIRMEE » | ✅ |

## Objets SQL avancés

| ID | Objet | Précondition | Action | Attendu | Obtenu (test → libellé) | Statut |
|---|---|---|---|---|---|---|
| T40 | Vue `v_equipements_catalogue` | Incident bloquant actif sur un équipement | Lecture par `EquipmentRepository` (liste et fiche) | `a_panne_bloquante = 1`, compteur d'incidents actifs | `test_catalogue_filtres.php` → « Test 9a … a_panne_bloquante=1, incidents_actifs=1 », « Test 9c - Fiche … » | ✅ |
| T41 | Vue `v_equipements_catalogue` (cas négatif) | Incident non bloquant ; incident bloquant résolu | Lecture | `a_panne_bloquante = 0` | `test_catalogue_filtres.php` → « Test 9b », « Test 9d - Incident bloquant résolu -> plus de panne bloquante » | ✅ |
| T42 | Vue `v_incidents_suivi` | Incident avec 2 interventions dont 1 en cours | Lecture par `IncidentRepository` | 2 interventions, 1 en cours | `test_interventions.php` → « Vue v_incidents_suivi : 2 interventions dont 1 en cours » | ✅ |
| T43 | Procédure `sp_creer_reservation` (CALL direct) | Créneau libre | `CALL sp_creer_reservation(...)` | Ligne `CONFIRMEE`, identifiant en sortie | `test_socle_http.php` → « CALL sp_creer_reservation -> réservation CONFIRMEE insérée, id en sortie » | ✅ |
| T44 | Procédure (refus) | Créneau déjà pris | Second `CALL` qui chevauche | `SIGNAL 45000 CRENEAU_OCCUPE` | `test_socle_http.php` → « CALL sur un créneau qui chevauche -> SIGNAL CRENEAU_OCCUPE » | ✅ |
| T45 | Procédure appelée par PHP | Via `ReservationRepository` | Création ; date passée ; panne | `CONFIRMEE` ; `422 DATE_PASSEE` ; `409 PANNE_BLOQUANTE` | `test_reservation.php` → « Date passée -> DATE_PASSEE 422 » ; `test_ev_mat_01.php` → « Panne bloquante, adhérent -> PANNE_BLOQUANTE 409 » | ✅ |
| T46 | Trigger `trg_incident_apres_insertion` | — | Insertion d'un incident | 1 ligne `NULL -> OUVERT` | `test_r6_incidents.php` → « Trigger insertion -> 1 ligne dans HISTORIQUE_INCIDENT » ; `test_socle_http.php` → « Trigger insertion : 1 ligne d'historique » | ✅ |
| T47 | Trigger `trg_incident_apres_modification` (effet) | Incident `OUVERT` | `UPDATE statut = 'EN_COURS'` | 1 ligne `OUVERT -> EN_COURS` | `test_socle_http.php` → « UPDATE du statut -> 1 ligne ajoutée OUVERT -> EN_COURS » | ✅ |
| T48 | Trigger (non-déclenchement) | Incident `OUVERT` | `UPDATE` du titre, statut inchangé | Aucune ligne ajoutée | `test_socle_http.php` → « UPDATE sans changement de statut -> trigger sans effet (toujours 1 ligne) » | ✅ |
| T50 | INC-MAT-01 | Incident `OUVERT` | Adhérent et sauts d'étape (formulaire, API) | Refus, base inchangée ; parcours légitime tracé | `test_inc_mat_01.php` (17 libellés) | ✅ |
| T49 | Reconstruction | Base vierge | `composer db:rebuild -- --database=…` | 11 tables, 2 vues, procédure, 2 triggers, jeu d'essai | Sortie de `db:rebuild` (voir [deploiement.md](deploiement.md)) | ✅ |

## Tests des règles contractuelles (résumé)

### R1 — Réservation prioritaire
- cas nominal : T01 (créneau ordinaire) et T03 (technicien sur créneau prioritaire) ;
- cas de refus : T02 (adhérent, `403 ATELIER_PRIORITAIRE`, rien en base) ;
- cas limite : T04 (panne et atelier en même temps : le motif des droits passe d'abord).

### R3 — Panne bloquante
- cas nominal : T10 (retour à la normale après résolution) ;
- cas de refus : T06, T07 (`409 PANNE_BLOQUANTE`, rien en base) ;
- cas limite : T08, T09 (seules les réservations à venir et actives sont marquées) ; T11, T12 (traitement technicien).

### R6 — Procédure d'un incident
- cas nominal : T13 ;
- cas de refus : T14 (saut d'étape), T15 (adhérent) ;
- cas limite : T16 (réouverture sans motif), T17 (interventions en cours).

## Non-régression après évolution (EV-MAT-01)

`test_ev_mat_01.php` (13 PASS) vérifie les trois motifs distincts (`ATELIER_PRIORITAIRE` 403, `PANNE_BLOQUANTE` 409, `CRENEAU_OCCUPE` 409), l'absence d'écriture en cas de refus, l'ordre des contrôles et un message différent par motif. La suite complète a été rejouée le 11/12/2026 après les corrections du jour : 173 PASS / 0 FAIL.

## Non-régression après incident (INC-MAT-01)

Incident reçu : INC-MAT-01 (clôture supposée d'un incident hors procédure). Conclusion : non reproduit, protections vérifiées ; aucune correction de code. Voir [rapport-incident.md](rapport-incident.md).

- Test ajouté : `test_inc_mat_01.php` (17 PASS) : adhérent refusé par formulaire et API, sauts d'étape du technicien refusés, état et historique inchangés en base après chaque refus, parcours légitime tracé avec l'auteur, R3 cohérente (409 pendant la panne, 201 après clôture).
- Scénario manuel rejouable : `tests/inc-mat-01-curl.sh` (curl sur le serveur, base de test).
- Tests rejoués : suite complète, 173 PASS / 0 FAIL.

## Anomalies connues

- Pas de route `GET /api/reservations/{id}` : l'en-tête `Location` d'une réservation créée désigne une adresse qui répond 404 (la réservation se lit dans `GET /api/reservations`).
- Côté HTML, un adhérent qui ouvre l'incident d'un autre est redirigé (303 vers `/mon-espace` avec un message) au lieu de recevoir un 403 ; l'API, elle, renvoie 403. Aucune donnée n'est affichée dans les deux cas.
- Le jeu d'essai contient encore une réservation `DEMANDEE` (id 2), état qu'aucun parcours ne crée plus depuis EV-MAT-01 ; elle sert à montrer la confirmation technicien.
- Extensions R8, R9, R10 non réalisées ; pas d'écran d'administration (UC12).
