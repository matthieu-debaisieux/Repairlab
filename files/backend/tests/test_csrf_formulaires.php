<?php

declare(strict_types=1);

/**
 * CSRF des formulaires HTML (middleware CsrfGuard), testé au niveau HTTP sur l'application réelle :
 * - jeton absent ou faux -> 403 + page d'erreur, et aucune écriture en base ;
 * - jeton valide -> parcours inchangé (303 puis GET) ;
 * - l'API JSON n'est pas concernée (protégée par ApiWriteGuard).
 */

use App\Repository\IncidentRepository;
use App\Service\IncidentService;

// Application HTTP complète (avant tout affichage : la session démarre ici).
require __DIR__ . '/http-app.php';

$database = require __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;

function checkC(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($details !== '' ? " ($details)" : '') . PHP_EOL;
}

const C_ID_EQUIPEMENT = 4;   // Poste de soudure n°1
const C_ID_ADHERENT = 3;     // Camille Durand
const C_ID_TECHNICIEN = 2;   // Karim Benali
const C_MESSAGE = 'Requête refusée : jeton de sécurité absent ou expiré. Rechargez la page.';

/** Vérifie un refus CSRF : 403, page HTML avec le message attendu. */
function estRefusCsrf($reponse): bool
{
    return $reponse->getStatusCode() === 403
        && str_contains((string) $reponse->getBody(), C_MESSAGE)
        && str_starts_with($reponse->getHeaderLine('Content-Type'), 'text/html');
}

// Jour libre sur l'équipement, loin du jeu d'essai.
$plus = 60;
do {
    $jour = (new DateTimeImmutable(sprintf('+%d day', $plus++)))->format('Y-m-d');
    $occupe = $database->has('RESERVATION', [
        'id_equipement' => C_ID_EQUIPEMENT,
        'date_debut[<]' => "$jour 23:59:59",
        'date_fin[>]' => "$jour 00:00:00",
        'statut' => ['DEMANDEE', 'CONFIRMEE'],
    ]) || $database->has('CRENEAU_PRIORITAIRE', [
        'id_equipement' => C_ID_EQUIPEMENT,
        'date_debut[<]' => "$jour 23:59:59",
        'date_fin[>]' => "$jour 00:00:00",
    ]);
} while ($occupe && $plus < 400);

$formReservation = ['equipmentId' => (string) C_ID_EQUIPEMENT, 'debut' => "{$jour}T10:00", 'fin' => "{$jour}T11:00"];
$reservationsCreees = [];
$incidentsCrees = [];

echo '=== TESTS CSRF DES FORMULAIRES HTML ===' . PHP_EOL . PHP_EOL;

try {
    // 1. Réservation : jeton absent puis faux -> 403, aucune réservation créée.
    $jetonValide = connecterComme(C_ID_ADHERENT, 'ADHERENT');
    $avant = (int) $database->count('RESERVATION');

    $r = httpForm($app, '/reservations', $formReservation);
    checkC('POST /reservations sans jeton -> 403 + page d\'erreur', estRefusCsrf($r), 'statut=' . $r->getStatusCode());

    $r = httpForm($app, '/reservations', $formReservation + ['csrf' => 'faux-jeton-123']);
    checkC('POST /reservations avec un faux jeton -> 403', estRefusCsrf($r), 'statut=' . $r->getStatusCode());

    $r = httpForm($app, '/reservations', $formReservation + ['csrf' => '']);
    checkC('POST /reservations avec un jeton vide -> 403', estRefusCsrf($r), 'statut=' . $r->getStatusCode());

    checkC('Refus CSRF : aucune réservation écrite en base', (int) $database->count('RESERVATION') === $avant);

    // 2. Parcours normal inchangé : jeton valide -> 303 vers /mon-espace, réservation créée.
    $r = httpForm($app, '/reservations', $formReservation + ['csrf' => $jetonValide]);
    $creee = $database->get('RESERVATION', ['id_reservation', 'statut'], [
        'id_equipement' => C_ID_EQUIPEMENT,
        'id_utilisateur' => C_ID_ADHERENT,
        'date_debut' => "$jour 10:00:00",
    ]);
    if (is_array($creee)) {
        $reservationsCreees[] = (int) $creee['id_reservation'];
    }
    checkC('POST /reservations avec jeton valide -> 303 Location /mon-espace',
        $r->getStatusCode() === 303 && $r->getHeaderLine('Location') === '/mon-espace',
        'statut=' . $r->getStatusCode() . ', Location=' . $r->getHeaderLine('Location'));
    checkC('Jeton valide : réservation CONFIRMEE écrite en base', ($creee['statut'] ?? null) === 'CONFIRMEE');

    $suite = $app->handle((new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', HTTP_TEST_BASE . '/mon-espace'));
    checkC('GET /mon-espace après la redirection -> 200', $suite->getStatusCode() === 200, 'statut=' . $suite->getStatusCode());

    // 3. Annulation sans jeton -> 403, réservation inchangée.
    if ($reservationsCreees !== []) {
        $r = httpForm($app, '/reservations/' . $reservationsCreees[0] . '/annuler', []);
        $statut = $database->get('RESERVATION', 'statut', ['id_reservation' => $reservationsCreees[0]]);
        checkC('POST /reservations/{id}/annuler sans jeton -> 403, statut inchangé',
            estRefusCsrf($r) && $statut === 'CONFIRMEE', "statut HTTP={$r->getStatusCode()}, réservation=$statut");
    }

    // 4. Signalement d'incident sans jeton -> 403, aucun incident créé.
    $avantInc = (int) $database->count('INCIDENT');
    $r = httpForm($app, '/incidents', ['equipmentId' => (string) C_ID_EQUIPEMENT, 'titre' => 'Test CSRF', 'description' => 'Ne doit pas être créé.']);
    checkC('POST /incidents sans jeton -> 403', estRefusCsrf($r), 'statut=' . $r->getStatusCode());
    checkC('Refus CSRF : aucun incident écrit en base', (int) $database->count('INCIDENT') === $avantInc);

    // 5. Transition et intervention (technicien) avec un faux jeton -> 403, rien ne change.
    $service = new IncidentService(new IncidentRepository($database));
    $inc = $service->signaler(C_ID_ADHERENT, C_ID_EQUIPEMENT, 'Test CSRF transition', 'Incident de test.', 'TECHNIQUE');
    $idInc = (int) $inc['id'];
    $incidentsCrees[] = $idInc;

    connecterComme(C_ID_TECHNICIEN, 'TECHNICIEN');
    $histAvant = (int) $database->count('HISTORIQUE_INCIDENT', ['id_incident' => $idInc]);
    $r = httpForm($app, "/incidents/$idInc/transition", ['nouvelEtat' => 'EN_COURS', 'csrf' => 'faux']);
    $statutInc = $database->get('INCIDENT', 'statut', ['id_incident' => $idInc]);
    checkC('POST /incidents/{id}/transition avec un faux jeton -> 403', estRefusCsrf($r), 'statut=' . $r->getStatusCode());
    checkC('Refus CSRF : incident toujours OUVERT, historique inchangé',
        $statutInc === 'OUVERT' && (int) $database->count('HISTORIQUE_INCIDENT', ['id_incident' => $idInc]) === $histAvant,
        "statut=$statutInc");

    $r = httpForm($app, "/incidents/$idInc/interventions", ['diagnostic' => 'Ne doit pas être créé.']);
    checkC('POST /incidents/{id}/interventions sans jeton -> 403, aucune intervention',
        estRefusCsrf($r) && (int) $database->count('INTERVENTION', ['id_incident' => $idInc]) === 0,
        'statut=' . $r->getStatusCode());

    // 6. Connexion et déconnexion sans jeton -> 403 ; la session reste ouverte.
    $r = httpForm($app, '/logout', []);
    checkC('POST /logout sans jeton -> 403, utilisateur toujours connecté',
        estRefusCsrf($r) && ($_SESSION['user']['id'] ?? null) === C_ID_TECHNICIEN, 'statut=' . $r->getStatusCode());

    deconnecter();
    $r = httpForm($app, '/login', ['email' => 'camille.durand@fabrique.example', 'password' => 'x']);
    checkC('POST /login sans jeton -> 403', estRefusCsrf($r), 'statut=' . $r->getStatusCode());

    // 7. L'API n'est pas soumise au jeton de formulaire : un corps JSON invalide donne 422, pas 403.
    connecterComme(C_ID_ADHERENT, 'ADHERENT');
    $r = httpJson($app, 'POST', '/api/reservations', ['equipmentId' => C_ID_EQUIPEMENT]);
    checkC('POST /api/reservations sans champ csrf -> pas de 403 CSRF (422 de validation)', $r->getStatusCode() === 422, 'statut=' . $r->getStatusCode());
    deconnecter();
} finally {
    if ($reservationsCreees !== []) {
        $database->delete('RESERVATION', ['id_reservation' => $reservationsCreees]);
    }
    if ($incidentsCrees !== []) {
        $database->delete('HISTORIQUE_INCIDENT', ['id_incident' => $incidentsCrees]);
        $database->delete('INCIDENT', ['id_incident' => $incidentsCrees]);
    }
    echo PHP_EOL . "Bilan CSRF : $passed PASS / $failed FAIL" . PHP_EOL;
}

exit($failed === 0 ? 0 : 1);
