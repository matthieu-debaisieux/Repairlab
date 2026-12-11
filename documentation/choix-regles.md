# Réservation de la personnalisation

**Étudiant :** Matthieu Debaisieux
**Projet :** RepairLab (La Fabrique Commune)
**Date :** choix fait pendant la semaine du 23 novembre 2026 ; fiche mise au propre le 11 décembre 2026
**Validation enseignant :** à faire signer (non renseignée dans le dépôt)

Source : [cahier-des-charges.md](cahier-des-charges.md) §5 et §6, et le sujet RepairLab de l'enseignant (familles et difficultés).

## 3 règles contractuelles à livrer

| ID | Famille | Difficulté | Entités concernées | Démo / cas de refus | État au 11/12 |
|---|---|---|---|---|---|
| R1 — La réservation prioritaire | planning / autorisation | intermédiaire | `CRENEAU_PRIORITAIRE`, `RESERVATION`, `EQUIPEMENT`, `UTILISATEUR` (rôle) | Créneau de l'atelier impression : l'adhérent est refusé (`403 ATELIER_PRIORITAIRE`, depuis EV-MAT-01), le technicien obtient une réservation `CONFIRMEE` rattachée au créneau | Livrée et testée |
| R3 — Panne bloquante | incident / disponibilité | intermédiaire | `INCIDENT` (`est_bloquant`, `statut`), `RESERVATION` (`a_verifier`), `EQUIPEMENT` | Imprimante Bambu avec incident bloquant en cours : nouvelle réservation refusée (`409 PANNE_BLOQUANTE`), réservation existante conservée et marquée « à vérifier » | Livrée et testée |
| R6 — Un incident suit une procédure | workflow / habilitation | accessible | `INCIDENT`, `HISTORIQUE_INCIDENT` (trigger), `UTILISATEUR` (rôle) | Saut `OUVERT → CLOTURE` refusé (`403 TRANSITION_INTERDITE`), adhérent refusé (403), réouverture sans motif refusée (`422 MOTIF_REQUIS`) ; chaque changement est tracé | Livrée et testée |

**Triplet trié (sans ordre) :** `R1 + R3 + R6`

## 3 extensions réservées

| Priorité | ID | Intérêt pour le client | Quand l'envisager ? | État au 11/12 |
|---:|---|---|---|---|
| 1 | R10 — Validation qualité avant remise en service | Une machine réparée ne revient pas en service sans diagnostic, action et résultat de test : la promesse « une machine en panne ne peut pas être utilisée par erreur » va jusqu'au bout | après socle et 3 contractuelles | Non faite. Le dossier d'intervention (diagnostic, action, résultat de test) existe déjà ; il manque le refus de remise en service |
| 2 | R8 — Trois pannes en trente jours | Repérer une machine qui tombe souvent en panne et imposer un contrôle documenté | si temps restant | Non faite. La colonne `EQUIPEMENT.controle_requis`, l'attribut `INCIDENT.est_technique` et la table `CONTROLE` existent en base |
| 3 | R9 — La vraie disponibilité expliquée | L'adhérent sait pourquoi une machine est indisponible sur une période (réservée, hors service, maintenance) | piste d'évolution | Non faite. La table `MAINTENANCE` existe en base ; la vue de disponibilité reste à écrire |

L'ordre de priorité reprend la logique du cahier des charges : R10 prolonge directement les interventions déjà réalisées ; R8 et R9 demandent un calcul supplémentaire.

## Mon scénario de démonstration en une phrase

> « Vendredi, je montrerai à un adhérent qui tente de réserver l'imprimante Bambu en panne, et l'application refuse (`409 PANNE_BLOQUANTE`) parce qu'un incident bloquant est en cours (R3) ; sur le créneau de l'atelier impression, elle refuse l'adhérent (`403 ATELIER_PRIORITAIRE`) mais accepte le technicien (R1). »

## Mon risque technique le plus important

> Garder la même décision partout : la règle R3 est vérifiée à la fois dans la procédure `sp_creer_reservation` et dans `ReservationRepository` (même définition d'un incident bloquant actif), et les formulaires HTML comme l'API doivent passer par le même service. Une différence entre ces chemins laisserait passer une réservation par une route et pas par l'autre. Parade : un seul service par règle, et des tests qui vérifient les mêmes motifs côté service et côté HTTP (`test_ev_mat_01.php`, `test_socle_http.php`).

## Vérifications avant validation

- [ ] même triplet interdit pour les étudiants ayant le même sujet — à confirmer par l'enseignant ;
- [x] deux familles différentes ou plus : planning / autorisation, incident / disponibilité, workflow / habilitation ;
- [x] au moins une règle multi-entités : R1 (créneau, réservation, rôle) et R3 (incident, réservations) ;
- [x] au moins une règle intermédiaire ou avancée : R1 et R3 (intermédiaires) ;
- [x] trois règles réellement démontrables, et non trois champs `required` (voir [recette.md](recette.md), T01 à T17) ;
- [x] extensions séparées de l'engagement contractuel ;
- [ ] date et validation enseignant.
