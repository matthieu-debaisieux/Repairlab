# Contrat API — RepairLab

Version initiale du 24 novembre 2026, alignée sur le code le 11 décembre 2026 (`files/backend/routes/api.php`, contrôleurs et services).

## Conventions

- Format JSON, encodage UTF-8, préfixe `/api`.
- Authentification : la même session que le site. Sans session, les routes protégées renvoient `401 UNAUTHENTICATED`. Un rôle insuffisant renvoie `403 FORBIDDEN`.
- Protection CSRF des écritures (`POST`) : `Content-Type: application/json` obligatoire (sinon `415 UNSUPPORTED_MEDIA_TYPE`), et si l'en-tête `Origin` est présent, il doit désigner le même site (sinon `403 CROSS_ORIGIN_FORBIDDEN`). Cela vaut aussi pour les routes sans corps (`/annuler`, `/confirmer`).
- Corps JSON : il doit être un objet JSON valide, sinon `400 INVALID_REQUEST`.
- Les règles métier sont identiques pour le site et pour l'API : elles vivent dans les services, jamais dans les vues ni dans le navigateur.
- Dates d'entrée : `AAAA-MM-JJ HH:MM:SS`, `AAAA-MM-JJTHH:MM:SS` ou `AAAA-MM-JJTHH:MM`.
- Succès : `{"data": ...}` pour les réservations et les incidents. Le catalogue (`/api/equipment`) renvoie directement le tableau ou l'objet.
- Erreur : `{"error": "PANNE_BLOQUANTE", "message": "Cette machine est en panne et indisponible pour le moment."}`

## Codes de statut

| Code | Usage |
|---|---|
| 200 | Lecture ou modification réussie |
| 201 | Création réussie, avec l'en-tête `Location` vers la ressource créée (réservation, incident) |
| 400 | JSON mal formé ou qui n'est pas un objet (`INVALID_REQUEST`) |
| 401 | Non connecté (`UNAUTHENTICATED`) |
| 403 | Droit insuffisant (`FORBIDDEN`, `ACCES_REFUSE`), créneau réservé à un atelier (`ATELIER_PRIORITAIRE`, R1), transition d'état interdite (`TRANSITION_INTERDITE`, R6), origine refusée |
| 404 | Ressource inconnue (`INCIDENT_INTROUVABLE`, `INTERVENTION_INTROUVABLE`…) |
| 409 | Conflit : panne bloquante (`PANNE_BLOQUANTE`, R3), créneau occupé (`CRENEAU_OCCUPE`), incident ou intervention modifié entre-temps (`ETAT_MODIFIE`) |
| 415 | `Content-Type` différent de `application/json` |
| 422 | Donnée invalide ou règle métier non respectée (`VALIDATION_ERROR`, `DATES_INVALIDES`, `DATE_PASSEE`, `MOTIF_REQUIS`, `TRANSITION_INVALIDE`, `STATUT_INVALIDE`, `INCIDENT_CLOS`, `INTERVENTION_TERMINEE`, `DIAGNOSTIC_REQUIS`, `INTERVENTIONS_EN_COURS`) |

## Routes implémentées

| Méthode | Route | Qui | Entrée | Succès | Erreurs |
|---|---|---|---|---|---|
| GET | `/api/health` | Public | | 200 `{"status": "ok"}` | |
| GET | `/api/equipment` | Public | `?q=`, `?category=` (identifiant ou libellé), `?status=` (`EN_SERVICE`, `HORS_SERVICE`) | 200 liste des équipements visibles (tableau, vide si aucun résultat) | 422 `VALIDATION_ERROR` (statut inconnu) |
| GET | `/api/equipment/{id}` | Public | | 200 fiche de l'équipement | 404 `EQUIPMENT_NOT_FOUND` |
| GET | `/api/reservations` | Connecté | | 200 réservations de l'utilisateur connecté (chacun ne voit que les siennes) | 401 |
| POST | `/api/reservations` | Connecté | `equipmentId`, `debut`, `fin` | 201 réservation `CONFIRMEE`, en-tête `Location: /api/reservations/{id}` | 401 ; 403 `ATELIER_PRIORITAIRE` (adhérent sur créneau prioritaire, R1) ; 404 `EQUIPEMENT_INCONNU` ; 409 `PANNE_BLOQUANTE` (R3) ; 409 `CRENEAU_OCCUPE` ; 422 `VALIDATION_ERROR`, `DATES_INVALIDES`, `DATE_PASSEE`, `REFERENCE_INVALIDE` |
| POST | `/api/reservations/{id}/annuler` | Propriétaire, technicien ou admin | | 200 réservation `ANNULEE` | 401 ; 403 `ACCES_REFUSE` ; 404 `RESERVATION_INTROUVABLE` ; 422 `TRANSITION_INVALIDE` (réservation déjà annulée, terminée ou passée) |
| POST | `/api/reservations/{id}/confirmer` | Technicien, admin | | 200 réservation `CONFIRMEE` | 401 ; 403 ; 404 `RESERVATION_INTROUVABLE` ; 409 `CRENEAU_OCCUPE` ; 422 `STATUT_INVALIDE` (statut différent de `DEMANDEE`) |
| POST | `/api/reservations/{id}/verification` | Technicien, admin | `decision` : `MAINTENIR` ou `ANNULER` | 200 réservation traitée (R3) | 401 ; 403 ; 404 `RESERVATION_INTROUVABLE` ; 409 `PANNE_BLOQUANTE` (maintien demandé alors que la panne bloquante est toujours active) ; 422 `STATUT_INVALIDE` (décision inconnue, réservation non marquée, ou modifiée entre-temps) ; 422 `TRANSITION_INVALIDE` (réservation annulée, terminée ou passée) |
| POST | `/api/incidents` | Connecté | `equipmentId`, `titre` (150 car. max), `description` (5000 car. max), `nature` (`TECHNIQUE` par défaut, ou `AUTRE`) | 201 incident `OUVERT`, en-tête `Location: /api/incidents/{id}` | 401 ; 404 `EQUIPEMENT_INCONNU` ; 422 `VALIDATION_ERROR` |
| GET | `/api/incidents/{id}` | Auteur, technicien ou admin | | 200 `{incident, history, actions, interventions}` | 401 ; 403 `ACCES_REFUSE` ; 404 `INCIDENT_INTROUVABLE` |
| POST | `/api/incidents/{id}/transition` | Technicien, admin | `nouvelEtat` (`OUVERT`, `EN_COURS`, `RESOLU`, `CLOTURE`), `motif` | 200 incident mis à jour (R6) | 401 ; 403 `ACCES_REFUSE`, `TRANSITION_INTERDITE` ; 404 `INCIDENT_INTROUVABLE` ; 409 `ETAT_MODIFIE` ; 422 `VALIDATION_ERROR` (état inconnu, motif de plus de 255 caractères), `MOTIF_REQUIS`, `INTERVENTIONS_EN_COURS` (passage à `RESOLU` avec une intervention encore en cours) |
| POST | `/api/incidents/{id}/bloquant` | Technicien, admin | `bloquant` (booléen) | 200 incident, avec `marked_reservations` : nombre de réservations marquées « à vérifier » (R3) | 401 ; 403 `ACCES_REFUSE` ; 404 `INCIDENT_INTROUVABLE` ; 422 `INCIDENT_CLOS` (incident `RESOLU` ou `CLOTURE`) |
| POST | `/api/incidents/{id}/interventions` | Technicien, admin | `diagnostic` (facultatif) | 201 intervention `EN_COURS` | 401 ; 403 `ACCES_REFUSE` ; 404 `INCIDENT_INTROUVABLE` ; 409 `ETAT_MODIFIE` ; 422 `INCIDENT_CLOS` (incident ni `OUVERT` ni `EN_COURS`), `VALIDATION_ERROR` |
| POST | `/api/incidents/{id}/interventions/{iid}` | Technicien, admin | `diagnostic`, `action`, `resultatTest` (chacun facultatif, 5000 car. max) | 200 intervention mise à jour | 401 ; 403 `ACCES_REFUSE` ; 404 `INTERVENTION_INTROUVABLE` (inconnue ou rattachée à un autre incident) ; 422 `INTERVENTION_TERMINEE`, `VALIDATION_ERROR` |
| POST | `/api/incidents/{id}/interventions/{iid}/terminer` | Technicien, admin | `diagnostic`, `action`, `resultatTest` (facultatifs, enregistrés avant la fin) | 200 intervention `TERMINEE` avec `ended_at` | 401 ; 403 `ACCES_REFUSE` ; 404 `INTERVENTION_INTROUVABLE` ; 409 `ETAT_MODIFIE` ; 422 `DIAGNOSTIC_REQUIS`, `INTERVENTION_TERMINEE`, `VALIDATION_ERROR` |

### Précisions

- **En-tête `Location` (201).** `POST /api/reservations` renvoie `Location: /api/reservations/{id}` et `POST /api/incidents` renvoie `Location: /api/incidents/{id}`. L'incident se relit avec `GET /api/incidents/{id}`. Limite connue : il n'existe pas encore de route `GET /api/reservations/{id}` ; une réservation se relit dans `GET /api/reservations`. Vérifié par `test_reservation.php` et `test_r6_incidents.php`. L'ouverture d'une intervention (201) ne renvoie pas d'en-tête `Location`.

- **R1 (EV-MAT-01).** Un technicien ou un administrateur peut réserver sur un créneau prioritaire : la réservation est `CONFIRMEE` et rattachée au créneau. Aucun parcours ne crée plus de réservation `DEMANDEE` ; la route `/confirmer` reste disponible. Voir `documentation/evolution-EV-MAT-01.md`.
- **Ordre des refus de `POST /api/reservations`.** Droits (`ATELIER_PRIORITAIRE`), puis validation (dates, équipement), puis état de la machine (`PANNE_BLOQUANTE`), puis disponibilité (`CRENEAU_OCCUPE`).
- **Réouverture (R6).** Il n'y a pas de route dédiée : on appelle `/transition` avec `nouvelEtat: "OUVERT"` depuis `RESOLU` ou `CLOTURE`. Le `motif` est obligatoire (3 caractères au moins), sinon `422 MOTIF_REQUIS`. Le changement est tracé par trigger dans `HISTORIQUE_INCIDENT`.
- **Vérification (R3).** `MAINTENIR` retire le marquage `a_verifier`. `ANNULER` passe la réservation à `ANNULEE` et conserve le marquage comme trace.
- **Bloquant (R3).** `bloquant` accepte aussi `1`, `"1"`, `"true"`, `"oui"`, `"on"`. Lever le blocage ne retire pas les marquages déjà posés.
- **Interventions.** Une intervention a la forme `{id, status, diagnostic, action, test_result, started_at, ended_at, incident_id, technicians: [{id, name}]}`. Dans le dossier, un champ absent garde sa valeur et une chaîne vide l'efface (`null`). Chaque membre du personnel qui ouvre, renseigne ou termine l'intervention est inscrit dans `PARTICIPER`. Une intervention `TERMINEE` n'est plus modifiable. Les dates viennent de l'horloge MySQL (`NOW()`). Le dossier complet (trois champs) n'est pas exigé pour terminer : il le sera pour la remise en service (R10).
- **Incident et interventions.** Ouvrir une intervention ne change pas l'état de l'incident. Un incident ne peut passer `RESOLU` tant qu'une de ses interventions est `EN_COURS` (`422 INTERVENTIONS_EN_COURS`).

## Routes prévues, non implémentées (R8, R9, R10)

Ces routes ne sont pas dans `routes/api.php`. Elles restent la cible de conception.

| Méthode | Route | Qui | Entrée | Succès | Erreurs |
|---|---|---|---|---|---|
| GET | `/api/equipment/{id}/availability` | Public | `?debut=&fin=` | 200 `{statut, raison}` (R9) | 400, 404 |
| POST | `/api/interventions/{id}/remise-en-service` | Technicien | | 200 machine `EN_SERVICE` (R10) | 401, 403, 404, 422 dossier incomplet |
| POST | `/api/equipment/{id}/controles` | Technicien | `compte_rendu` | 201, lève `controle_requis` (R8) | 400, 401, 403, 404 |

## Exemples de réponse

Refus d'une réservation sur machine en panne (R3) :

```json
{"error": "PANNE_BLOQUANTE", "message": "Cette machine est en panne et indisponible pour le moment."}
```

Refus d'une réservation d'adhérent sur créneau prioritaire (R1) :

```json
{"error": "ATELIER_PRIORITAIRE", "message": "Ce créneau est réservé à un atelier encadré. Choisissez un autre horaire ou contactez l'accueil."}
```

Refus d'une transition (R6) :

```json
{"error": "TRANSITION_INTERDITE", "message": "Vous ne pouvez pas revenir en arrière : rouvrez l'incident avec un motif."}
```

Disponibilité (R9, prévu) :

```json
{"statut": "MAINTENANCE", "raison": "Maintenance du 25/11 au 27/11 : remplacement du tube laser."}
```

## Points validés

- Un adhérent voit uniquement ses réservations : oui (`GET /api/reservations`).
- La confirmation d'une demande passe par une route dédiée : `POST /api/reservations/{id}/confirmer`.
