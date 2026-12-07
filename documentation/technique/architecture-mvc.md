# Architecture MVC et Slim — RepairLab

## Le trajet d'une requête

```mermaid
flowchart LR
    A[Navigateur ou client API] -->|HTTP| B[Route Slim]
    B --> C[Contrôleur]
    C --> D[Service métier]
    D --> E[Repository]
    E -->|Medoo / PDO| F[(MySQL 8)]
    C -->|HTML| G[Vue PHP]
    C -->|JSON| H[Réponse API]
```

## Rôle de chaque couche

| Couche | Rôle | Ce qu'elle ne fait pas |
|---|---|---|
| Route | Associe une méthode et une URL à un contrôleur | Aucune logique |
| Contrôleur | Lit la requête, appelle le service, choisit HTML ou JSON, renvoie le bon code HTTP | Ne contient aucune règle métier ni SQL |
| Service | Applique les règles métier (R1, R3, R6 ; R8, R9, R10 prévues) et les droits | Ne connaît ni HTML ni SQL |
| Repository | Lit et écrit en base avec Medoo ; appelle la procédure stockée | Ne prend aucune décision métier |
| Vue | Affiche du HTML échappé | Ne fait ni SQL ni décision de droit |
| Base de données | Contraintes, vues (`v_equipements_catalogue`, `v_incidents_suivi`), triggers d'historique, procédure stockée `sp_creer_reservation` | |

Fichiers réels : `src/Controller` (`EquipmentController`, `ReservationController`, `IncidentController`, `AuthController`), `src/Service` (`EquipmentService`, `ReservationService`, `IncidentService`, `TechnicienDashboardService`, `AuthService`), `src/Repository` (dans `files/backend`), et les vues dans `files/frontend/templates/`.

## Où vit chaque règle

| Règle | Service concerné | Aide de la base |
|---|---|---|
| R1 Réservation prioritaire | `ReservationService` | Table `CRENEAU_PRIORITAIRE` |
| R3 Panne bloquante | `ReservationService` (refus, traitement « à vérifier ») et `IncidentService` (qualification, marquage) | Procédure `sp_creer_reservation` (`PANNE_BLOQUANTE`), colonne `RESERVATION.a_verifier` |
| R6 Procédure d'un incident | `IncidentService` | Triggers d'historique (`HISTORIQUE_INCIDENT`) |
| R8 Trois pannes en trente jours (prévue) | Service d'équipement | Colonne `EQUIPEMENT.controle_requis`, table `CONTROLE` |
| R9 Disponibilité expliquée (prévue) | Service de disponibilité | Vue de disponibilité (à créer) |
| R10 Validation qualité (prévue) | Service d'intervention | Contrainte sur le dossier |

## Premier parcours à expliquer : la liste des équipements

```mermaid
sequenceDiagram
    participant N as Navigateur
    participant R as Route Slim
    participant C as Contrôleur
    participant S as Service
    participant P as Repository
    participant B as MySQL 8
    N->>R: GET /equipements
    R->>C: appelle la méthode de liste
    C->>S: demande les équipements visibles
    S->>P: lit les équipements
    P->>B: SELECT sur la vue v_equipements_catalogue
    B-->>P: lignes
    P-->>S: tableau d'équipements
    S-->>C: données
    C-->>N: page HTML (ou JSON sur /api/equipment)
```

## Principes

- Les règles s'appliquent de la même façon via un formulaire HTML et via l'API : le contrôleur appelle le même service.
- Les vues PHP et tout client de l'API ne décident jamais d'une règle : ils affichent ce que renvoie le serveur, y compris les refus.
- Aucune requête SQL concaténée avec des données utilisateur : requêtes paramétrées uniquement.
