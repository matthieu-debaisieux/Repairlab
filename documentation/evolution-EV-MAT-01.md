# Évolution EV-MAT-01 — Motifs de refus d'une réservation

Note reconstituée le 3 décembre 2026 à partir du code et des tests. Le code fait foi.

| Élément | Valeur |
|---|---|
| Règles concernées | R1 (réservation prioritaire), R3 (panne bloquante), socle (chevauchement) |
| Commits | `af8f1d8` du 25 novembre 2026 (« Add reservation management workflows \| tâches et issues EV-MAT-01 ») ; `8dae2b8` du 26 novembre 2026 (« Ajoute la fiche équipement et la réservation ») |
| Code | `files/backend/src/Domain/ReservationRefusee.php`, `files/backend/src/Service/ReservationService.php`, `files/backend/database/03_procedures.sql` |
| Tests | `files/backend/tests/test_ev_mat_01.php` (et `test_reservation.php`, `test_recette_mardi.php`) |

## 1. Besoin

Avant l'évolution, un refus de réservation n'expliquait pas toujours sa cause. L'adhérent ne savait pas si la machine était en panne, déjà prise, ou réservée à un atelier.

L'évolution donne **trois motifs de refus distincts**. Chacun a un code stable, un statut HTTP et un message. Le formulaire HTML et l'API utilisent le même motif.

## 2. Les trois motifs

| Code | Statut HTTP | Cause | Message affiché |
|---|---|---|---|
| `ATELIER_PRIORITAIRE` | 403 | Un adhérent demande un créneau réservé à un atelier encadré (R1). C'est une question de droits. | « Ce créneau est réservé à un atelier encadré. Choisissez un autre horaire ou contactez l'accueil. » |
| `PANNE_BLOQUANTE` | 409 | La machine a un incident bloquant à l'état `OUVERT` ou `EN_COURS` (R3). | « Cette machine est en panne et indisponible pour le moment. » |
| `CRENEAU_OCCUPE` | 409 | Une autre réservation chevauche la période demandée. | « Ce créneau est déjà réservé pour cette machine. » |

Les codes et messages sont définis une seule fois, dans `ReservationRefusee::REFUS`.

- HTML : le message est affiché en message flash, puis redirection vers la fiche de l'équipement.
- API : réponse `{"error": "<CODE>", "message": "<message>"}` avec le statut HTTP du motif.

## 3. Changement de R1 : plus de `DEMANDEE`

**Avant.** Un adhérent sur un créneau prioritaire obtenait une réservation `DEMANDEE`. Un technicien la confirmait ensuite.

**Après.** Un adhérent sur un créneau prioritaire est **refusé** (`403 ATELIER_PRIORITAIRE`). Aucune réservation n'est créée.

Le refus est apparu dans `af8f1d8`. Le commit `8dae2b8` a retiré le dernier reste du statut `DEMANDEE` à la création, centralisé les motifs dans `ReservationRefusee` et ajouté `test_ev_mat_01.php`.

Un technicien ou un administrateur peut toujours réserver ce créneau : il affecte la machine à l'atelier. Sa réservation est `CONFIRMEE` et rattachée au créneau (`id_creneau`).

Toute réservation créée est donc `CONFIRMEE`. La fonction de confirmation (`ReservationService::confirmerDemande`, routes `/technicien/reservations/{id}/confirmer` et `/api/reservations/{id}/confirmer`) est conservée pour un usage futur. Elle ne traite que des réservations `DEMANDEE`, que plus aucun parcours ne crée.

## 4. Ordre des contrôles

Quand plusieurs motifs s'appliquent, le premier contrôle gagne :

1. **Droits** : `ATELIER_PRIORITAIRE` (403), vérifié dans `ReservationService::creer`.
2. **Validation** : `DATES_INVALIDES`, `DATE_PASSEE` (422), `EQUIPEMENT_INCONNU` (404), dans la procédure `sp_creer_reservation`.
3. **État de la machine** : `PANNE_BLOQUANTE` (409), dans la procédure.
4. **Disponibilité** : `CRENEAU_OCCUPE` (409), dans la procédure.

Les droits passent d'abord : un adhérent sur un créneau prioritaire d'une machine en panne reçoit `ATELIER_PRIORITAIRE`, pas `PANNE_BLOQUANTE`. Il n'a pas à connaître l'état de la machine pour un créneau qui ne lui est pas ouvert.

La procédure signale le refus par `SIGNAL SQLSTATE '45000'` avec le code en message. `ReservationRefusee::fromPdo` le traduit en refus métier. Les contrôles et l'insertion se font dans la même transaction.

Une panne bloquante refuse aussi un technicien : elle ne dépend pas du rôle.

## 5. Tests (`tests/test_ev_mat_01.php`)

Le test travaille sur des dates relatives (J+31, J+32). Il crée ses propres lignes et les supprime à la fin. Il affiche un bilan `PASS / FAIL`.

| Scénario | Résultat attendu |
|---|---|
| Machine en panne bloquante, adhérent | `PANNE_BLOQUANTE` 409, aucune réservation créée |
| Machine en panne bloquante, technicien | `PANNE_BLOQUANTE` aussi |
| Panne et créneau prioritaire, adhérent | `ATELIER_PRIORITAIRE` (les droits d'abord) |
| Incident passé à `RESOLU` | La réservation redevient possible (`CONFIRMEE`) |
| Créneau prioritaire, adhérent | `ATELIER_PRIORITAIRE` 403, aucune réservation créée |
| Créneau libre et autorisé | `CONFIRMEE` |
| Créneau déjà pris | `CRENEAU_OCCUPE` 409 |
| Contrat des trois codes | 403 / 409 / 409, un message distinct par motif |

`test_reservation.php` et `test_recette_mardi.php` vérifient aussi qu'un technicien obtient `CONFIRMEE` sur un créneau prioritaire.

Lancement : `composer test:db` depuis `files/backend/`.
