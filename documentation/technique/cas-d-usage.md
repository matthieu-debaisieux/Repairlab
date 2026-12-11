# Acteurs et cas d'usage — RepairLab

## Acteurs

| Acteur | Rôle |
|---|---|
| Visiteur | Consulte la vitrine et le catalogue public |
| Adhérent | Réserve des créneaux, signale un problème |
| Technicien | Traite les incidents et les interventions, valide les demandes prioritaires |
| Administrateur | Gère les comptes et l'inventaire |

## Cas d'usage

| N° | Cas d'usage | Acteur | Règle |
|---|---|---|---|
| UC1 | Consulter le catalogue et la fiche d'un équipement | Visiteur, adhérent | Socle |
| UC2 | Se connecter, se déconnecter | Tous | Socle |
| UC3 | Voir la disponibilité d'une machine avec sa raison | Visiteur, adhérent | R9 |
| UC4 | Réserver un créneau | Adhérent | Socle, R1, R3 |
| UC5 | Annuler une réservation, consulter « mes créneaux » | Adhérent | Socle |
| UC6 | Affecter la machine à un atelier sur un créneau prioritaire (réservation `CONFIRMEE`) ; confirmer une demande `DEMANDEE` existante | Technicien autorisé | R1 |
| UC7 | Signaler un problème sur une machine | Adhérent | Socle |
| UC8 | Faire avancer un incident (démarrer, résoudre, clôturer, rouvrir) | Technicien | R6 |
| UC9 | Renseigner le dossier d'intervention et remettre la machine en service | Technicien | R10 |
| UC10 | Documenter un contrôle et lever `CONTROLE_REQUIS` | Technicien | R8 |
| UC11 | Consulter le tableau de bord de disponibilité | Technicien | Socle, R8, R9 |
| UC12 | Gérer les comptes et l'inventaire | Administrateur | Socle — **non implémenté** |

## État de réalisation

- Réalisés : UC1, UC2, UC4, UC5, UC6, UC7, UC8, ainsi que le suivi des interventions (diagnostic, action, résultat de test) et le tableau de bord technicien (partie socle de UC11).
- Non réalisés : UC3 (R9), UC9 pour la remise en service (R10), UC10 (R8), et **UC12 : il n'y a pas d'écran d'administration**. Les comptes et l'inventaire se gèrent uniquement par les scripts SQL (`02_seed.sql`). Un administrateur a les mêmes droits qu'un technicien dans l'application.

## Scénarios de démonstration

**R1 — Réservation prioritaire (modifiée par EV-MAT-01).** Je suis un adhérent, je veux réserver l'imprimante 3D pendant l'atelier d'initiation. Comme ce créneau est réservé aux ateliers encadrés, l'application refuse la demande avec le motif `403 ATELIER_PRIORITAIRE` et un message clair ; aucune réservation n'est créée. Un technicien (ou un administrateur) qui réserve le même créneau affecte la machine à l'atelier : sa réservation est directement `CONFIRMEE` et rattachée au créneau. Voir `documentation/evolution-EV-MAT-01.md`.

**R3 — Panne bloquante.** Je suis un adhérent, je veux réserver l'imprimante Bambu. Comme un incident bloquant est ouvert (`OUVERT` ou `EN_COURS`), l'application refuse la réservation. Ma réservation déjà existante est conservée et marquée « à vérifier ».

**R6 — Procédure d'un incident.** Je suis un adhérent, je veux clôturer un incident. Comme seul un technicien peut changer l'état et que l'ordre est `OUVERT`, `EN_COURS`, `RESOLU`, `CLOTURE`, l'application refuse avec un code 403. Un technicien passe ensuite l'incident à l'état suivant, et le changement est tracé.

**R8 — Trois pannes en trente jours.** Je suis un technicien, je signale un troisième incident technique sur la même machine en trente jours. Comme le seuil est atteint, le tableau de bord affiche `CONTROLE_REQUIS` jusqu'à un contrôle documenté.

**R9 — Disponibilité expliquée.** Je suis un adhérent, je veux savoir si la découpeuse est libre jeudi. Comme elle est en maintenance ce jour-là, l'application répond `MAINTENANCE` et donne la raison.

**R10 — Validation qualité.** Je suis un technicien, je veux remettre l'imprimante en service. Comme le dossier n'a ni action ni résultat de test, l'application refuse. Après saisie du dossier complet, la remise en service est acceptée.
