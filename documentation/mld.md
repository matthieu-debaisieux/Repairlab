# Modèle logique des données (MLD) — RepairLab

Généré le 11 décembre 2026 à partir de `files/backend/database/01_schema.sql` (11 tables). Le MCD de référence est dans `documentation/Looping1.lo1` (Looping), exporté en image ci-dessous.

## MCD (Merise, export Looping)

![MCD RepairLab](MCD.png)

Passage au MLD : chaque entité devient une table ; une association 1,1 – 0,n donne une clé étrangère côté 1,1 (par exemple `signaler` → `INCIDENT.id_utilisateur`) ; `affecter` (0,1) donne la clé étrangère facultative `RESERVATION.id_creneau` ; `participer` (n – n) devient la table `PARTICIPER`. Deux colonnes de règles ont été ajoutées au MLD sans figurer sur le MCD : `RESERVATION.a_verifier` (R3) et `EQUIPEMENT.controle_requis` (R8).

Notation : **clé primaire en gras**, `#` = clé étrangère, `?` = valeur facultative (NULL autorisé).

## MLD textuel

- **CATEGORIE_EQUIPEMENT** (**id_categorie**, libelle)
  - `libelle` unique
- **UTILISATEUR** (**id_utilisateur**, nom, email, mot_de_passe_hash, role)
  - `email` unique ; `role` ∈ {`ADMIN`, `TECHNICIEN`, `ADHERENT`}, défaut `ADHERENT`
- **EQUIPEMENT** (**id_equipement**, nom, statut_technique, localisation?, description?, visible_public, controle_requis, #id_categorie)
  - `statut_technique` ∈ {`EN_SERVICE`, `HORS_SERVICE`} ; `controle_requis` réservé à R8 (non réalisée)
  - `id_categorie` → CATEGORIE_EQUIPEMENT (ON DELETE RESTRICT)
- **MAINTENANCE** (**id_maintenance**, date_debut, date_fin, motif?, #id_equipement) — prévue pour R9 (non réalisée)
  - `date_debut < date_fin` ; `id_equipement` → EQUIPEMENT
- **CONTROLE** (**id_controle**, date_controle, compte_rendu, #id_utilisateur, #id_equipement) — prévue pour R8 (non réalisée)
  - `id_utilisateur` → UTILISATEUR ; `id_equipement` → EQUIPEMENT
- **CRENEAU_PRIORITAIRE** (**id_creneau**, date_debut, date_fin, libelle_atelier, #id_equipement) — R1
  - `date_debut < date_fin` ; `id_equipement` → EQUIPEMENT
- **RESERVATION** (**id_reservation**, date_debut, date_fin, statut, a_verifier, #id_utilisateur, #id_equipement, #id_creneau?)
  - `statut` ∈ {`DEMANDEE`, `CONFIRMEE`, `ANNULEE`, `TERMINEE`} ; `date_debut < date_fin` ; `a_verifier` = marquage R3
  - `id_utilisateur` → UTILISATEUR ; `id_equipement` → EQUIPEMENT ; `id_creneau` → CRENEAU_PRIORITAIRE (ON DELETE SET NULL), renseigné quand un technicien affecte la machine à l'atelier (R1)
- **INCIDENT** (**id_incident**, titre, description, date_signalement, date_resolution?, statut, est_technique, est_bloquant, #id_equipement, #id_utilisateur)
  - `statut` ∈ {`OUVERT`, `EN_COURS`, `RESOLU`, `CLOTURE`} (R6) ; `est_bloquant` (R3) ; `date_resolution ≥ date_signalement`
  - `id_equipement` → EQUIPEMENT ; `id_utilisateur` (auteur du signalement) → UTILISATEUR
- **HISTORIQUE_INCIDENT** (**id_historique**, ancien_etat?, nouvel_etat, date_changement, motif?, #id_incident, #id_utilisateur) — R6, alimentée par trigger
  - `ancien_etat` NULL pour la ligne de création ; `id_incident` → INCIDENT ; `id_utilisateur` (auteur du changement) → UTILISATEUR
- **INTERVENTION** (**id_intervention**, etat, diagnostic?, action?, resultat_test?, date_debut, date_fin?, #id_incident)
  - `etat` ∈ {`EN_COURS`, `TERMINEE`} ; `date_fin ≥ date_debut` ; `id_incident` → INCIDENT
- **PARTICIPER** (**#id_utilisateur, #id_intervention**) — association N–N technicien / intervention
  - `id_utilisateur` → UTILISATEUR ; `id_intervention` → INTERVENTION (ON DELETE CASCADE)

## Diagramme (Mermaid)

```mermaid
erDiagram
    CATEGORIE_EQUIPEMENT ||--o{ EQUIPEMENT : classe
    EQUIPEMENT ||--o{ MAINTENANCE : "est maintenu"
    EQUIPEMENT ||--o{ CONTROLE : "est contrôlé"
    UTILISATEUR ||--o{ CONTROLE : effectue
    EQUIPEMENT ||--o{ CRENEAU_PRIORITAIRE : "a pour créneau"
    EQUIPEMENT ||--o{ RESERVATION : "est réservé"
    UTILISATEUR ||--o{ RESERVATION : réserve
    CRENEAU_PRIORITAIRE |o--o{ RESERVATION : affecte
    EQUIPEMENT ||--o{ INCIDENT : concerne
    UTILISATEUR ||--o{ INCIDENT : signale
    INCIDENT ||--o{ HISTORIQUE_INCIDENT : trace
    UTILISATEUR ||--o{ HISTORIQUE_INCIDENT : "change l'état"
    INCIDENT ||--o{ INTERVENTION : "est traité par"
    UTILISATEUR ||--o{ PARTICIPER : participe
    INTERVENTION ||--o{ PARTICIPER : "réunit"

    CATEGORIE_EQUIPEMENT {
        int id_categorie PK
        varchar libelle UK
    }
    UTILISATEUR {
        int id_utilisateur PK
        varchar nom
        varchar email UK
        varchar mot_de_passe_hash
        varchar role
    }
    EQUIPEMENT {
        int id_equipement PK
        varchar nom
        varchar statut_technique
        varchar localisation
        text description
        boolean visible_public
        boolean controle_requis
        int id_categorie FK
    }
    MAINTENANCE {
        int id_maintenance PK
        datetime date_debut
        datetime date_fin
        varchar motif
        int id_equipement FK
    }
    CONTROLE {
        int id_controle PK
        datetime date_controle
        text compte_rendu
        int id_utilisateur FK
        int id_equipement FK
    }
    CRENEAU_PRIORITAIRE {
        int id_creneau PK
        datetime date_debut
        datetime date_fin
        varchar libelle_atelier
        int id_equipement FK
    }
    RESERVATION {
        int id_reservation PK
        datetime date_debut
        datetime date_fin
        varchar statut
        boolean a_verifier
        int id_utilisateur FK
        int id_equipement FK
        int id_creneau FK "NULL possible"
    }
    INCIDENT {
        int id_incident PK
        varchar titre
        text description
        datetime date_signalement
        datetime date_resolution
        varchar statut
        boolean est_technique
        boolean est_bloquant
        int id_equipement FK
        int id_utilisateur FK
    }
    HISTORIQUE_INCIDENT {
        int id_historique PK
        varchar ancien_etat
        varchar nouvel_etat
        datetime date_changement
        varchar motif
        int id_incident FK
        int id_utilisateur FK
    }
    INTERVENTION {
        int id_intervention PK
        varchar etat
        text diagnostic
        text action
        text resultat_test
        datetime date_debut
        datetime date_fin
        int id_incident FK
    }
    PARTICIPER {
        int id_utilisateur PK, FK
        int id_intervention PK, FK
    }
```

## Objets SQL avancés liés au modèle

| Objet | Fichier | Tables lues / écrites |
|---|---|---|
| Vue `v_equipements_catalogue` | `05_views.sql` | EQUIPEMENT, CATEGORIE_EQUIPEMENT, INCIDENT, RESERVATION |
| Vue `v_incidents_suivi` | `05_views.sql` | INCIDENT, EQUIPEMENT, UTILISATEUR, HISTORIQUE_INCIDENT, INTERVENTION |
| Procédure `sp_creer_reservation` | `03_procedures.sql` | lit EQUIPEMENT, INCIDENT, RESERVATION ; écrit RESERVATION |
| Triggers `trg_incident_apres_insertion`, `trg_incident_apres_modification` | `04_triggers.sql` | écrivent HISTORIQUE_INCIDENT après INSERT / UPDATE de statut sur INCIDENT |

## Remarque sur les contraintes `CHECK`

Les contraintes `CHECK` du schéma (rôles, statuts, ordre des dates) ne sont **appliquées par MySQL qu'à partir de la version 8.0.16**. Sur MySQL 5.7 (MAMP, utilisé pour les tests du 11/12/2026), elles sont acceptées mais ignorées (vérifié le 11/12/2026 sur la base de test : un rôle `PIRATE` a été inséré sans erreur, puis supprimé) : les valeurs sont alors garanties par l'application (services, procédure `sp_creer_reservation`) et non par la base.
