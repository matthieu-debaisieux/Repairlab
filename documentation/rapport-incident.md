# Rapport d'investigation — INC-MAT-01

**Étudiant :** Matthieu Debaisieux  **Projet :** RepairLab  **Date :** 11 décembre 2026 (signalement reçu le jeudi 26 novembre 2026)
**Issue reçue :** INC-MAT-01 « Clôture supposée d'une panne sans intervention »  **Issue de suivi / dépôt personnel :** à créer sur GitHub avec ce rapport (voir §6)
**Version / commit analysé :** `97dcfc7` (branche `main`) — code applicatif identique au commit `d304369`
**Environnement de test :** Windows 11, PHP 8.5.11 (serveur intégré), MySQL 5.7.24 (MAMP), base de test `bts_inc` reconstruite depuis les scripts versionnés, `curl`
**Statut proposé :** **Non reproduit — protections vérifiées**

## 1. Qualification

**Signalement du testeur (non confirmé) :** Sarah P. (animatrice, personnage fictif) a vu le ticket de la découpeuse laser à l'état *Ouvert*, a « cliqué assez vite dans le formulaire », puis l'a vu *Clôturé* plus tard. Elle ne se souvient pas d'avoir saisi un diagnostic et pense avoir changé de compte (technicien puis adhérent). Question posée : peut-on clôturer un ticket sans respecter la procédure ?

**Règle métier et comportement attendu :**
- **R6** : `OUVERT → EN_COURS → RESOLU → CLOTURE` ; un saut d'étape est refusé ; seul le personnel (technicien, administrateur) change l'état, y compris par requête directe ; chaque changement est tracé dans `HISTORIQUE_INCIDENT` (trigger `trg_incident_apres_modification`) avec l'auteur et la date ; un retour arrière exige une réouverture avec motif.
- **R3** : tant qu'un incident bloquant est `OUVERT` ou `EN_COURS`, la machine ne peut pas être réservée ; une clôture « artificielle » rendrait la machine réservable à tort.

**Impact, gravité présumée, justification :** moyenne à haute si le défaut existait : un adhérent ou un saut d'étape pourrait remettre en circulation une machine en panne (R3) et casser la traçabilité (R6).

**Faits connus / hypothèses / informations manquantes :**
- Connu : un incident sur la découpeuse, vu `Ouvert` puis `Clôturé` le 26/11 vers 14 h 19.
- Inconnu : l'identifiant de l'incident, le compte réellement utilisé pour chaque clic, les heures exactes, l'existence d'une intervention.
- Sans rapport avec un changement d'état en base : poste, Ubuntu, Firefox, écran 1366 × 768, étiqueteuse, redémarrage du routeur. L'état est décidé par le serveur ; le navigateur ne fait qu'envoyer un formulaire.

**Questions à adresser au testeur :** identifiant (ou titre exact) de l'incident ; heure approximative de chaque clic ; compte connecté au moment des clics (nom affiché dans l'en-tête) ; le formulaire utilisé était-il « Changer l'état » sur la page de l'incident ?

## 2. Hypothèses et stratégie

| Hypothèse | Pourquoi la tester ? | Protocole | Résultat |
|---|---|---|---|
| H1 — Un adhérent peut changer l'état (formulaire ou requête directe) | Le témoin pense avoir été connecté en adhérent | Compte adhérent : `POST /incidents/{id}/transition` avec un jeton CSRF valide, puis `POST /api/incidents/{id}/transition` ; contrôle SQL | **Réfutée** : 403 dans les deux canaux, état et historique inchangés (T01–T03) |
| H2 — Un technicien peut sauter des étapes | « Clôturé » directement depuis « Ouvert » | Compte technicien : `OUVERT → CLOTURE` par formulaire et par API, `OUVERT → RESOLU` par API ; contrôle SQL | **Réfutée** : formulaire → message « Transition interdite », API → `403 TRANSITION_INTERDITE`, base inchangée (T04–T06) |
| H3 — Un technicien a enchaîné légitimement les trois étapes, sans intervention | Le formulaire ne propose que l'étape suivante ; trois validations rapides mènent à `CLOTURE` ; aucun diagnostic n'est demandé pour clôturer | Parcours `EN_COURS`, `RESOLU`, `CLOTURE` par un technicien sans aucune intervention ; lecture de l'historique | **Plausible et conforme à R6** : accepté, chaque étape tracée avec l'auteur (T08). Clôturer sans intervention est permis dans le périmètre livré (voir §5, limites) |
| H4 — Le poste client (étiqueteuse, réseau, écran) a modifié l'état | Évoqué par le témoin | Lecture du code : la décision est prise dans `IncidentService::changerEtat`, côté serveur | **Réfutée** : aucun chemin client ne modifie la base sans passer par ces contrôles |
| H5 — Le témoin a regardé deux incidents différents | Identifiant inconnu ; le jeu d'essai n'a aucun incident sur la découpeuse | Impossible à trancher sans l'identifiant | **Informations nécessaires** (question au testeur) |

## 3. Jeu de données

**Compte(s) et rôle(s) :** Camille Durand (id 3, `ADHERENT`) et Karim Benali (id 2, `TECHNICIEN`), comptes fictifs de `02_seed.sql` (mot de passe de démonstration `repairlab2026`).
**IDs, relations et états initiaux (fictifs) :** découpeuse laser = équipement 3, `EN_SERVICE`, sans incident. T00 crée l'incident **3** (signalé par Camille via le formulaire), `OUVERT`, non bloquant, une ligne d'historique `NULL → OUVERT`.
**Dates/heures ou horloge de référence :** exécution le 11/12/2026 à 09 h 56 (horloge du poste et de MySQL) ; réservation d'essai le 31/12/2026 de 10 h à 11 h.
**Comment restaurer le jeu d'essai :** `composer db:rebuild -- --database=bts_inc --yes`, puis serveur sur cette base :
`DB_NAME=bts_inc php -d variables_order=EGPCS -S 127.0.0.1:8080 -t public public/router.php` et `DB_NAME=bts_inc bash tests/inc-mat-01-curl.sh`.

## 4. Essais et preuves

Script rejouable : [`files/backend/tests/inc-mat-01-curl.sh`](../files/backend/tests/inc-mat-01-curl.sh) (curl, cookies dans un dossier temporaire jamais affiché, état lu directement en SQL). Résultats de l'exécution du 11/12/2026 à 09 h 56 :

| ID | Préconditions | Étapes / UI ou HTTP direct | Méthode, URI, statut | Base avant/après | Observé | Conforme ? |
|---|---|---|---|---|---|---|
| T00 | Camille connectée | Signalement par le formulaire de la fiche | `POST /incidents` → 303 `/incidents/3` | après : `OUVERT`, `est_bloquant=0`, historique `NULL→OUVERT (utilisateur 3)` | Incident créé, tracé par le trigger d'insertion | ✅ |
| T01 | Camille, jeton CSRF valide | Formulaire, `nouvelEtat=CLOTURE` | `POST /incidents/3/transition` → **403** « Accès interdit — Droits insuffisants pour cette action. » | `OUVERT`, 1 ligne → inchangé | Refus serveur (middleware de rôle) | ✅ |
| T02 | Camille | API, `{"nouvelEtat":"CLOTURE"}` | `POST /api/incidents/3/transition` → **403** `{"error":"FORBIDDEN"}` | inchangé | Refus serveur | ✅ |
| T03 | Camille | API, `{"bloquant":true}` | `POST /api/incidents/3/bloquant` → **403** `FORBIDDEN` | inchangé | L'adhérent ne peut pas non plus qualifier la panne | ✅ |
| T04 | Karim connecté | Formulaire, `nouvelEtat=CLOTURE` depuis `OUVERT` | `POST /incidents/3/transition` → **303** `/incidents/3` ; la page affiche « Transition interdite : OUVERT vers CLOTURE. Les états se suivent dans l'ordre OUVERT, EN_COURS, RESOLU, CLOTURE. » | `OUVERT`, 1 ligne → inchangé | Refus métier affiché, rien d'écrit | ✅ |
| T05 | Karim | API, `CLOTURE` | `POST /api/incidents/3/transition` → **403** `TRANSITION_INTERDITE` | inchangé | Refus | ✅ |
| T06 | Karim | API, `RESOLU` | `POST /api/incidents/3/transition` → **403** `TRANSITION_INTERDITE` | `OUVERT`, 1 ligne | Refus | ✅ |
| T07 | Karim puis Camille | Qualification bloquante, puis réservation de la découpeuse | `POST /api/incidents/3/bloquant` → 200 ; `POST /api/reservations` → **409** `PANNE_BLOQUANTE` ; `GET /api/equipment/3` → `a_panne_bloquante=1` | `est_bloquant=1`, aucune réservation créée | R3 cohérente pendant la panne | ✅ |
| T08 | Karim | API : `EN_COURS`, `RESOLU`, `CLOTURE` | 3 × **200** | après : `CLOTURE` ; historique `OUVERT→EN_COURS`, `EN_COURS→RESOLU`, `RESOLU→CLOTURE`, toutes avec utilisateur 2 | Parcours légitime accepté et tracé, **sans intervention** | ✅ (R6) |
| T09 | Camille | Réservation de la découpeuse après résolution | `POST /api/reservations` → **201**, `Location: /api/reservations/6` | réservation 6 `CONFIRMEE` | Retour à la normale (R3) | ✅ |
| T10 | Karim | Retour arrière `CLOTURE → OUVERT` sans motif, puis avec motif | → **422** `MOTIF_REQUIS` ; puis **200** | historique `CLOTURE→OUVERT (utilisateur 2, motif « Controle INC-MAT-01 »)` | Réouverture explicite et tracée | ✅ |

**Nombre d'essais / reproductibilité :** scénario complet exécuté une fois sur base neuve après mise au point du script ; T04 rejoué une seconde fois en suivant la redirection (message affiché, base inchangée : `OUVERT`, 5 lignes d'historique). Le même scénario est automatisé dans `test_inc_mat_01.php` (17 PASS).
**Variantes :** formulaire HTML et API JSON ; adhérent et technicien ; transition vers l'étape suivante et sauts de une ou deux étapes ; incident bloquant.
**Logs utiles, sans données secrètes :** aucune erreur PHP ni 500 ; les refus sont des réponses métier (403, 409, 422). Aucun cookie ni jeton n'est reproduit ici.
**Code et mécanisme serveur examinés :**
- `routes/web.php` et `routes/api.php` : `/incidents/{id}/transition` protégé par `RequireRole(['TECHNICIEN','ADMIN'])` dans les deux canaux ;
- `IncidentService::changerEtat` : table des transitions `NEXT` (étape suivante uniquement), réouverture seulement depuis `RESOLU`/`CLOTURE` avec motif, `422 INTERVENTIONS_EN_COURS` si une intervention est en cours ;
- trigger `trg_incident_apres_modification` (`04_triggers.sql`) : une ligne d'historique pour chaque changement de statut, auteur pris dans `@app_user_id` ;
- middleware `CsrfGuard` : un formulaire sans jeton valide est refusé avant le contrôleur.

## 5. Décision argumentée

- [ ] **Bug confirmé**
- [x] **Non reproduit, protections vérifiées** — essais, garde-fous et limites explicités.
- [ ] **Informations complémentaires nécessaires** — partiellement : l'identifiant de l'incident permettrait de lire son historique réel (H5).
- [ ] **Non applicable au périmètre livré**

**Preuve des contrôles serveur/base :** un adhérent ne change l'état ni par le formulaire ni par l'API (403) ; un technicien ne saute aucune étape (refus formulaire et API) ; dans tous ces cas, `INCIDENT.statut` et `HISTORIQUE_INCIDENT` sont inchangés en base. Le parcours légitime est tracé avec son auteur. R3 reste cohérente pendant et après la panne.

**Explication la plus probable du récit :** H3. Sur la page de l'incident, le menu « Changer l'état » ne propose que l'étape suivante ; trois validations successives par un compte technicien mènent légitimement à `CLOTURE`. Chaque étape est tracée : l'historique de l'incident réel indiquerait qui a cliqué et à quelle heure.

**Test conservé :** `files/backend/tests/test_inc_mat_01.php` (ajouté à `composer test:db`) : 17 PASS. Suite complète rejouée : **173 PASS / 0 FAIL** le 11/12/2026.

**Risques résiduels et limites :**
- **Clôturer sans intervention ni diagnostic est possible** dans la version livrée. R6 n'exige que l'ordre des états. L'exigence d'un dossier complet est la règle **R10**, extension non réalisée ; seule une intervention *en cours* bloque le passage à `RESOLU`. Proposition : l'inscrire au backlog (exiger au moins une intervention terminée avec diagnostic avant `RESOLU`), après accord du client, car cela modifie R6.
- Un administrateur a les mêmes droits qu'un technicien sur les incidents.
- Constaté pendant l'investigation, sans lien avec le signalement : le serveur intégré de PHP ignore une variable comme `DB_NAME` passée dans le terminal si `variables_order` ne contient pas `E` (php.ini par défaut : `GPCS`), et lit alors la base du `.env`. Pour viser une base de test, lancer le serveur avec `-d variables_order=EGPCS`. La procédure de déploiement a été corrigée en conséquence.

## 6. Réponse au testeur

> Bonjour Sarah,
> Nous avons examiné votre signalement INC-MAT-01 (« clôture supposée d'une panne sans intervention »). Nous avons testé, sur une copie de test de l'application avec des comptes fictifs, un incident de la découpeuse à l'état Ouvert : clôture directe avec un compte adhérent (formulaire et requête directe), sauts d'étape avec un compte technicien, puis le parcours normal.
> Nous avons constaté que toutes les tentatives hors procédure sont refusées par le serveur et que rien n'est modifié en base : un adhérent ne peut pas changer l'état d'un incident, et un technicien ne peut avancer que d'une étape à la fois (Ouvert, En cours, Résolu, Clôturé). Chaque changement est enregistré avec son auteur et son heure. L'imprimante d'étiquettes, l'écran ou le réseau ne peuvent pas modifier l'état d'un ticket.
> En revanche, un technicien peut aujourd'hui clôturer un incident en trois étapes sans avoir saisi de diagnostic : c'est le comportement prévu de la version actuelle ; l'obligation d'un dossier complet fait partie d'une évolution non livrée, que nous proposons d'ajouter au backlog.
> Les preuves et le test automatique sont dans le dépôt : `documentation/rapport-incident.md`, `files/backend/tests/test_inc_mat_01.php` et `files/backend/tests/inc-mat-01-curl.sh` (version `v1.0.0`).
> Conclusion / statut : non reproduit — protections vérifiées.
> Limites et prochaine action : pouvez-vous nous indiquer l'identifiant ou le titre exact de l'incident et l'heure de vos clics ? Son historique nous dira quel compte a fait chaque changement.
> Cordialement,
> Matthieu Debaisieux

## 7. Contrôle final
- [ ] Captures légendées, si utiles — non réalisées (preuves HTTP et SQL textuelles ci-dessus)
- [x] Requête/réponse HTTP expurgée des secrets
- [x] Données SQL avant/après
- [x] Test automatisé ou scénario rejouable (`test_inc_mat_01.php`, `inc-mat-01-curl.sh`)
- [x] Correction/commit si nécessaire — aucune correction de code nécessaire ; test de non-régression commité
- [x] Limites explicitement formulées
- [x] Réponse professionnelle au testeur (à publier en commentaire de l'issue de suivi)
