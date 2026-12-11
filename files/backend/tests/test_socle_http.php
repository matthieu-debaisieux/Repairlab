<?php

declare(strict_types=1);

/**
 * Socle testé au niveau HTTP sur l'application réelle, plus deux contrôles SQL directs :
 * - connexion / déconnexion, accès par URL directe selon le rôle ;
 * - statuts de l'API : 400, 401, 403, 404, 415, 422 ;
 * - procédure sp_creer_reservation appelée par CALL (effet et refus) ;
 * - trigger de modification : pas de ligne d'historique quand le statut ne change pas.
 * Utilise les comptes du jeu d'essai (02_seed.sql, mot de passe de démonstration).
 */

use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

// Application HTTP complète (avant tout affichage : la session démarre ici).
require __DIR__ . '/http-app.php';

$database = require __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;

function checkS(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($details !== '' ? " ($details)" : '') . PHP_EOL;
}

function httpGet($app, string $path)
{
    return $app->handle((new ServerRequestFactory())->createServerRequest('GET', HTTP_TEST_BASE . $path));
}

/** POST brut vers l'API (corps et Content-Type libres). */
function httpBrut($app, string $path, string $contentType, string $corps)
{
    return $app->handle((new ServerRequestFactory())
        ->createServerRequest('POST', HTTP_TEST_BASE . $path)
        ->withHeader('Content-Type', $contentType)
        ->withBody((new StreamFactory())->createStream($corps)));
}

const S_MDP_DEMO = 'repairlab2026';       // compte fictif du jeu d'essai
const S_ID_ADHERENT = 3;                 // Camille Durand
const S_ID_INCIDENT_AUTRE = 2;           // incident du seed signalé par Inès Petit (id 5)

$reservationsCreees = [];
$incidentsCrees = [];

echo '=== TESTS SOCLE : CONNEXION, RÔLES, API, OBJETS SQL ===' . PHP_EOL . PHP_EOL;

try {
    // 1. Connexion
    deconnecter();
    $jeton = $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $r = httpForm($app, '/login', ['email' => 'camille.durand@fabrique.example', 'password' => 'mauvais', 'csrf' => $jeton]);
    checkS('Connexion avec un mauvais mot de passe -> 401, pas de session',
        $r->getStatusCode() === 401 && !isset($_SESSION['user']), 'statut=' . $r->getStatusCode());

    $r = httpForm($app, '/login', ['email' => 'camille.durand@fabrique.example', 'password' => S_MDP_DEMO, 'csrf' => $_SESSION['csrf']]);
    checkS('Connexion adhérent valide -> 303 /mon-espace, rôle ADHERENT en session',
        $r->getStatusCode() === 303 && $r->getHeaderLine('Location') === '/mon-espace' && ($_SESSION['user']['role'] ?? null) === 'ADHERENT',
        'statut=' . $r->getStatusCode());

    // 2. Accès par URL directe selon le rôle (adhérent connecté)
    $r = httpGet($app, '/technicien');
    checkS('Adhérent sur /technicien par URL directe -> 403', $r->getStatusCode() === 403, 'statut=' . $r->getStatusCode());

    $r = httpForm($app, '/incidents/' . S_ID_INCIDENT_AUTRE . '/transition', ['nouvelEtat' => 'RESOLU', 'csrf' => $_SESSION['csrf']]);
    $statut = $database->get('INCIDENT', 'statut', ['id_incident' => S_ID_INCIDENT_AUTRE]);
    checkS('Adhérent POST /incidents/{id}/transition avec jeton valide -> 403, état inchangé',
        $r->getStatusCode() === 403 && $statut === 'EN_COURS', "statut HTTP={$r->getStatusCode()}, incident=$statut");

    $r = httpGet($app, '/incidents/' . S_ID_INCIDENT_AUTRE);
    checkS('Adhérent sur l\'incident d\'un autre (HTML) -> 303 vers /mon-espace',
        $r->getStatusCode() === 303 && $r->getHeaderLine('Location') === '/mon-espace', 'statut=' . $r->getStatusCode());

    // 3. API, adhérent connecté
    $r = httpGet($app, '/api/incidents/' . S_ID_INCIDENT_AUTRE);
    checkS('API GET incident d\'un autre -> 403 ACCES_REFUSE',
        $r->getStatusCode() === 403 && (corpsJson($r)['error'] ?? '') === 'ACCES_REFUSE', 'statut=' . $r->getStatusCode());

    $r = httpJson($app, 'POST', '/api/incidents/' . S_ID_INCIDENT_AUTRE . '/transition', ['nouvelEtat' => 'CLOTURE']);
    checkS('API transition par un adhérent -> 403 FORBIDDEN',
        $r->getStatusCode() === 403 && (corpsJson($r)['error'] ?? '') === 'FORBIDDEN', 'statut=' . $r->getStatusCode());

    $r = httpGet($app, '/api/incidents/999999');
    checkS('API GET incident inconnu -> 404 INCIDENT_INTROUVABLE',
        $r->getStatusCode() === 404 && (corpsJson($r)['error'] ?? '') === 'INCIDENT_INTROUVABLE', 'statut=' . $r->getStatusCode());

    $r = httpBrut($app, '/api/reservations', 'application/json', '{"equipmentId": 1,');
    checkS('API POST JSON mal formé -> 400', $r->getStatusCode() === 400, 'statut=' . $r->getStatusCode());

    $r = httpBrut($app, '/api/reservations', 'text/plain', 'equipmentId=1');
    checkS('API POST en text/plain -> 415', $r->getStatusCode() === 415, 'statut=' . $r->getStatusCode());

    $r = httpJson($app, 'POST', '/api/reservations', ['equipmentId' => 1, 'debut' => 'demain', 'fin' => 'après']);
    checkS('API POST dates illisibles -> 422 VALIDATION_ERROR',
        $r->getStatusCode() === 422 && (corpsJson($r)['error'] ?? '') === 'VALIDATION_ERROR', 'statut=' . $r->getStatusCode());

    // 4. Déconnexion puis accès anonyme
    $r = httpForm($app, '/logout', ['csrf' => $_SESSION['csrf']]);
    checkS('Déconnexion -> 303 /login', $r->getStatusCode() === 303 && $r->getHeaderLine('Location') === '/login', 'statut=' . $r->getStatusCode());
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start(); // Session::logout() a détruit la session : on en rouvre une vide.
    }

    $r = httpGet($app, '/mon-espace');
    checkS('Anonyme sur /mon-espace -> 303 /login', $r->getStatusCode() === 303 && $r->getHeaderLine('Location') === '/login', 'statut=' . $r->getStatusCode());

    $r = httpGet($app, '/api/reservations');
    checkS('Anonyme API GET /api/reservations -> 401 UNAUTHENTICATED',
        $r->getStatusCode() === 401 && (corpsJson($r)['error'] ?? '') === 'UNAUTHENTICATED', 'statut=' . $r->getStatusCode());

    $r = httpGet($app, '/api/equipment/999999');
    checkS('API GET équipement inconnu -> 404 EQUIPMENT_NOT_FOUND', $r->getStatusCode() === 404, 'statut=' . $r->getStatusCode());

    $r = httpGet($app, '/api/equipment?q=zzz-aucun-resultat');
    checkS('API GET catalogue sans résultat -> 200 et tableau vide',
        $r->getStatusCode() === 200 && (string) $r->getBody() === '[]', 'corps=' . (string) $r->getBody());

    // 5. Procédure stockée : CALL direct (effet puis refus)
    $jour = (new DateTimeImmutable('+90 day'))->format('Y-m-d');
    $pdo = $database->pdo;
    $pdo->prepare('CALL sp_creer_reservation(?, 5, ?, ?, \'CONFIRMEE\', NULL, @id_proc)')
        ->execute([S_ID_ADHERENT, "$jour 08:00:00", "$jour 09:00:00"]);
    $idProc = (int) $pdo->query('SELECT @id_proc')->fetchColumn();
    if ($idProc > 0) {
        $reservationsCreees[] = $idProc;
    }
    $ligne = $database->get('RESERVATION', ['statut', 'id_equipement'], ['id_reservation' => $idProc]);
    checkS('CALL sp_creer_reservation -> réservation CONFIRMEE insérée, id en sortie',
        $idProc > 0 && ($ligne['statut'] ?? '') === 'CONFIRMEE' && (int) ($ligne['id_equipement'] ?? 0) === 5, "id=$idProc");

    $message = '';
    try {
        $pdo->prepare('CALL sp_creer_reservation(?, 5, ?, ?, \'CONFIRMEE\', NULL, @id_proc)')
            ->execute([S_ID_ADHERENT, "$jour 08:30:00", "$jour 09:30:00"]);
    } catch (PDOException $e) {
        $message = $e->getMessage();
    }
    checkS('CALL sur un créneau qui chevauche -> SIGNAL CRENEAU_OCCUPE', str_contains($message, 'CRENEAU_OCCUPE'), $message);

    // 6. Trigger de modification : effet si le statut change, aucun effet sinon
    $database->insert('INCIDENT', [
        'titre' => 'Test trigger', 'description' => 'Contrôle du trigger.', 'statut' => 'OUVERT',
        'est_technique' => 1, 'est_bloquant' => 0, 'id_equipement' => 5, 'id_utilisateur' => S_ID_ADHERENT,
    ]);
    $idInc = (int) $database->id();
    $incidentsCrees[] = $idInc;
    $nb = fn () => (int) $database->count('HISTORIQUE_INCIDENT', ['id_incident' => $idInc]);
    checkS('Trigger insertion : 1 ligne d\'historique', $nb() === 1, 'lignes=' . $nb());

    $database->update('INCIDENT', ['titre' => 'Test trigger modifié', 'est_bloquant' => 0], ['id_incident' => $idInc]);
    checkS('UPDATE sans changement de statut -> trigger sans effet (toujours 1 ligne)', $nb() === 1, 'lignes=' . $nb());

    $database->update('INCIDENT', ['statut' => 'EN_COURS'], ['id_incident' => $idInc]);
    $derniere = $database->get('HISTORIQUE_INCIDENT', ['ancien_etat', 'nouvel_etat'], ['id_incident' => $idInc, 'ORDER' => ['id_historique' => 'DESC']]);
    checkS('UPDATE du statut -> 1 ligne ajoutée OUVERT -> EN_COURS',
        $nb() === 2 && ($derniere['ancien_etat'] ?? '') === 'OUVERT' && ($derniere['nouvel_etat'] ?? '') === 'EN_COURS', 'lignes=' . $nb());
} finally {
    if ($reservationsCreees !== []) {
        $database->delete('RESERVATION', ['id_reservation' => $reservationsCreees]);
    }
    if ($incidentsCrees !== []) {
        $database->delete('HISTORIQUE_INCIDENT', ['id_incident' => $incidentsCrees]);
        $database->delete('INCIDENT', ['id_incident' => $incidentsCrees]);
    }
    echo PHP_EOL . "Bilan socle : $passed PASS / $failed FAIL" . PHP_EOL;
}

exit($failed === 0 ? 0 : 1);
