<?php

declare(strict_types=1);

/**
 * Non-régression INC-MAT-01 — « clôture supposée d'une panne sans intervention ».
 * Rejoue au niveau HTTP (application réelle) le scénario du rapport documentation/rapport-incident.md :
 * - un adhérent ne peut changer l'état d'un incident ni par le formulaire, ni par l'API ;
 * - un technicien ne peut pas sauter d'étape (formulaire et API) ;
 * - après chaque refus, l'état et l'historique en base sont inchangés ;
 * - le parcours légitime est tracé avec l'auteur ; R3 reste cohérente (réservation refusée
 *   tant que l'incident bloquant est actif, de nouveau possible après résolution).
 */

// Application HTTP complète (avant tout affichage : la session démarre ici).
require __DIR__ . '/http-app.php';

$database = require __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;

function checkM(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($details !== '' ? " ($details)" : '') . PHP_EOL;
}

const M_ID_DECOUPEUSE = 3;
const M_ID_ADHERENT = 3;    // Camille Durand
const M_ID_TECHNICIEN = 2;  // Karim Benali

$incidentsCrees = [];
$reservationsCrees = [];

/** Statut et nombre de lignes d'historique de l'incident, lus en base. */
function etatIncident($database, int $id): string
{
    return $database->get('INCIDENT', 'statut', ['id_incident' => $id])
        . '/' . $database->count('HISTORIQUE_INCIDENT', ['id_incident' => $id]);
}

echo '=== NON-RÉGRESSION INC-MAT-01 : CLÔTURE SANS PROCÉDURE ===' . PHP_EOL . PHP_EOL;

try {
    // Préparation : l'adhérente signale un incident sur la découpeuse (API) -> OUVERT, 1 ligne d'historique.
    connecterComme(M_ID_ADHERENT, 'ADHERENT');
    $r = httpJson($app, 'POST', '/api/incidents', [
        'equipmentId' => M_ID_DECOUPEUSE, 'titre' => 'INC-MAT-01 non-regression', 'description' => 'Laser hors service.',
    ]);
    $id = (int) (corpsJson($r)['data']['id'] ?? 0);
    if ($id > 0) {
        $incidentsCrees[] = $id;
    }
    checkM('Préparation : incident OUVERT avec 1 ligne d\'historique', $id > 0 && etatIncident($database, $id) === 'OUVERT/1', etatIncident($database, $id));

    // 1. Adhérent : clôture par le formulaire (jeton valide) puis par l'API.
    $jeton = $_SESSION['csrf'];
    $r = httpForm($app, "/incidents/$id/transition", ['nouvelEtat' => 'CLOTURE', 'csrf' => $jeton]);
    checkM('Adhérent, formulaire, CLOTURE -> 403', $r->getStatusCode() === 403, 'statut=' . $r->getStatusCode());
    $r = httpJson($app, 'POST', "/api/incidents/$id/transition", ['nouvelEtat' => 'CLOTURE']);
    checkM('Adhérent, API, CLOTURE -> 403 FORBIDDEN', $r->getStatusCode() === 403 && (corpsJson($r)['error'] ?? '') === 'FORBIDDEN');
    $r = httpJson($app, 'POST', "/api/incidents/$id/transition", ['nouvelEtat' => 'EN_COURS']);
    checkM('Adhérent, API, même l\'étape suivante EN_COURS -> 403', $r->getStatusCode() === 403);
    checkM('Après les refus adhérent : OUVERT, historique inchangé', etatIncident($database, $id) === 'OUVERT/1', etatIncident($database, $id));

    // 2. Technicien : saut d'étape par le formulaire puis par l'API.
    $jeton = connecterComme(M_ID_TECHNICIEN, 'TECHNICIEN');
    $r = httpForm($app, "/incidents/$id/transition", ['nouvelEtat' => 'CLOTURE', 'csrf' => $jeton]);
    $flash = (string) ($_SESSION['_flash']['error'] ?? '');
    checkM('Technicien, formulaire, OUVERT -> CLOTURE : 303 vers l\'incident avec message de refus',
        $r->getStatusCode() === 303 && $r->getHeaderLine('Location') === "/incidents/$id" && str_contains($flash, 'Transition interdite'),
        $flash);
    unset($_SESSION['_flash']);
    foreach (['CLOTURE', 'RESOLU'] as $cible) {
        $r = httpJson($app, 'POST', "/api/incidents/$id/transition", ['nouvelEtat' => $cible]);
        checkM("Technicien, API, OUVERT -> $cible : 403 TRANSITION_INTERDITE",
            $r->getStatusCode() === 403 && (corpsJson($r)['error'] ?? '') === 'TRANSITION_INTERDITE');
    }
    checkM('Après les sauts refusés : OUVERT, historique inchangé', etatIncident($database, $id) === 'OUVERT/1', etatIncident($database, $id));

    // 3. R3 : incident qualifié bloquant -> réservation refusée, catalogue cohérent.
    $r = httpJson($app, 'POST', "/api/incidents/$id/bloquant", ['bloquant' => true]);
    checkM('Technicien qualifie l\'incident bloquant -> 200', $r->getStatusCode() === 200);
    $jour = (new DateTimeImmutable('+120 day'))->format('Y-m-d');
    connecterComme(M_ID_ADHERENT, 'ADHERENT');
    $resa = ['equipmentId' => M_ID_DECOUPEUSE, 'debut' => "$jour 10:00:00", 'fin' => "$jour 11:00:00"];
    $r = httpJson($app, 'POST', '/api/reservations', $resa);
    checkM('Réservation pendant la panne bloquante -> 409 PANNE_BLOQUANTE',
        $r->getStatusCode() === 409 && (corpsJson($r)['error'] ?? '') === 'PANNE_BLOQUANTE');
    $fiche = corpsJson(httpJson($app, 'GET', '/api/equipment/' . M_ID_DECOUPEUSE));
    checkM('Catalogue : a_panne_bloquante = 1', (int) ($fiche['a_panne_bloquante'] ?? 0) === 1);

    // 4. Parcours légitime : chaque étape est tracée avec le technicien comme auteur.
    connecterComme(M_ID_TECHNICIEN, 'TECHNICIEN');
    foreach (['EN_COURS', 'RESOLU', 'CLOTURE'] as $etape) {
        $r = httpJson($app, 'POST', "/api/incidents/$id/transition", ['nouvelEtat' => $etape]);
        checkM("Technicien, étape suivante $etape -> 200", $r->getStatusCode() === 200);
    }
    $historique = $database->select('HISTORIQUE_INCIDENT', ['ancien_etat', 'nouvel_etat', 'id_utilisateur'], [
        'id_incident' => $id, 'ORDER' => 'id_historique',
    ]);
    $trace = implode(' | ', array_map(static fn ($h) => ($h['ancien_etat'] ?? 'NULL') . '>' . $h['nouvel_etat'] . '@' . $h['id_utilisateur'], $historique));
    checkM('Historique : 4 lignes, transitions dans l\'ordre, auteur technicien',
        $trace === 'NULL>OUVERT@3 | OUVERT>EN_COURS@2 | EN_COURS>RESOLU@2 | RESOLU>CLOTURE@2', $trace);

    // 5. R3 après résolution : la réservation redevient possible.
    connecterComme(M_ID_ADHERENT, 'ADHERENT');
    $r = httpJson($app, 'POST', '/api/reservations', $resa);
    $idResa = (int) (corpsJson($r)['data']['id'] ?? 0);
    if ($idResa > 0) {
        $reservationsCrees[] = $idResa;
    }
    checkM('Après clôture : réservation acceptée (201)', $r->getStatusCode() === 201, 'statut=' . $r->getStatusCode());
    deconnecter();
} finally {
    if ($reservationsCrees !== []) {
        $database->delete('RESERVATION', ['id_reservation' => $reservationsCrees]);
    }
    if ($incidentsCrees !== []) {
        $database->delete('HISTORIQUE_INCIDENT', ['id_incident' => $incidentsCrees]);
        $database->delete('INCIDENT', ['id_incident' => $incidentsCrees]);
    }
    echo PHP_EOL . "Bilan INC-MAT-01 : $passed PASS / $failed FAIL" . PHP_EOL;
}

exit($failed === 0 ? 0 : 1);
