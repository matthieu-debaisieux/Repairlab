<?php

declare(strict_types=1);

use App\Domain\ReservationRefusee;
use App\Repository\CreneauPrioritaireRepository;
use App\Repository\IncidentRepository;
use App\Repository\ReservationRepository;
use App\Service\IncidentService;
use App\Service\ReservationService;
use App\Service\TechnicienDashboardService;

/**
 * R3 : un technicien traite les réservations marquées « à vérifier » (maintien ou annulation).
 * Le test crée ses propres lignes sur une machine sans incident du jeu d'essai et les supprime à la fin.
 */
$database = require __DIR__ . '/bootstrap.php';

$reservationRepo = new ReservationRepository($database);
$reservations = new ReservationService($reservationRepo, new CreneauPrioritaireRepository($database));
$incidents = new IncidentService(new IncidentRepository($database));

$passed = 0;
$failed = 0;

function checkT(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($details !== '' ? " ($details)" : '') . PHP_EOL;
}

function refusT(callable $action): ?ReservationRefusee
{
    try {
        $action();
    } catch (ReservationRefusee $e) {
        return $e;
    }

    return null;
}

const T_EQUIPEMENT = 5;   // PC de conception n°2 : aucun incident dans le jeu d'essai
const T_ADHERENT = 3;
const T_TECHNICIEN = 2;

function reservationT($database, int $decalageJours): int
{
    $jour = date('Y-m-d', strtotime("$decalageJours day"));
    $database->insert('RESERVATION', [
        'date_debut' => "$jour 09:00:00",
        'date_fin' => "$jour 10:00:00",
        'statut' => 'CONFIRMEE',
        'a_verifier' => 0,
        'id_utilisateur' => T_ADHERENT,
        'id_equipement' => T_EQUIPEMENT,
    ]);

    return (int) $database->id();
}

function ligneT($database, int $id): array
{
    return $database->get('RESERVATION', ['statut', 'a_verifier'], ['id_reservation' => $id]) ?: [];
}

/** Ligne de findAVerifier() pour une réservation, ou null si elle n'y figure pas. */
function dansListe(ReservationRepository $repo, int $id): ?array
{
    foreach ($repo->findAVerifier() as $row) {
        if ((int) $row['id_reservation'] === $id) {
            return $row;
        }
    }

    return null;
}

$reservationsCreees = [];
$incidentsCrees = [];

// La qualification bloquante marque aussi les réservations déjà présentes sur la machine :
// on relève celles qui ne sont pas marquées pour les remettre en état à la fin.
$aRestaurer = $database->select('RESERVATION', 'id_reservation', [
    'id_equipement' => T_EQUIPEMENT,
    'a_verifier' => 0,
]);
$aRestaurer = is_array($aRestaurer) ? $aRestaurer : [];

if ($database->has('INCIDENT', ['id_equipement' => T_EQUIPEMENT, 'est_bloquant' => 1, 'statut' => ['OUVERT', 'EN_COURS']])) {
    fwrite(STDERR, "Refus : la machine " . T_EQUIPEMENT . " a déjà un incident bloquant actif, le test ne serait pas fiable.\n");
    exit(1);
}

echo "=== TESTS R3 : TRAITEMENT DES RÉSERVATIONS « À VÉRIFIER » ===" . PHP_EOL . PHP_EOL;

try {
    $a = reservationT($database, 20);
    $b = reservationT($database, 21);
    $c = reservationT($database, 22);
    array_push($reservationsCreees, $a, $b, $c);

    $inc = $incidents->signaler(T_ADHERENT, T_EQUIPEMENT, 'Test R3 traitement', 'Écran noir au démarrage.', 'TECHNIQUE');
    $idInc = (int) $inc['id'];
    $incidentsCrees[] = $idInc;
    $incidents->definirBloquant($idInc, true, 'TECHNICIEN');
    checkT('Préparation : 3 réservations marquées', (int) (ligneT($database, $a)['a_verifier'] ?? 0) === 1
        && (int) (ligneT($database, $c)['a_verifier'] ?? 0) === 1);

    // 1. Droits et validation
    $e = refusT(fn () => $reservations->traiterVerification($a, 'MAINTENIR', 'ADHERENT'));
    checkT('Adhérent -> ACCES_REFUSE 403', $e !== null && $e->reason === 'ACCES_REFUSE' && $e->httpStatus === 403);

    $e = refusT(fn () => $reservations->traiterVerification($a, 'SUPPRIMER', 'TECHNICIEN'));
    checkT('Décision inconnue -> STATUT_INVALIDE 422', $e !== null && $e->reason === 'STATUT_INVALIDE' && $e->httpStatus === 422);

    $e = refusT(fn () => $reservations->traiterVerification(999999, 'ANNULER', 'TECHNICIEN'));
    checkT('Réservation inconnue -> RESERVATION_INTROUVABLE 404', $e !== null && $e->reason === 'RESERVATION_INTROUVABLE' && $e->httpStatus === 404);

    // 2. Tableau de bord : la réservation apparaît, panne signalée active
    $ligne = dansListe($reservationRepo, $a);
    checkT('Tableau de bord : réservation listée, panne active', $ligne !== null && $ligne['panne_active'] === true);

    $tableau = (new TechnicienDashboardService($database))->getDashboardData();
    checkT(
        'Tableau de bord technicien : clé et compteur des réservations à vérifier',
        count($tableau['to_check_reservations'] ?? []) === (int) ($tableau['kpis']['to_check_reservations_count'] ?? -1)
            && count($tableau['to_check_reservations']) >= 3
    );

    // 3. Maintien refusé tant que la panne bloquante est active
    $e = refusT(fn () => $reservations->traiterVerification($a, 'MAINTENIR', 'TECHNICIEN'));
    checkT('Maintien pendant la panne -> PANNE_BLOQUANTE 409', $e !== null && $e->reason === 'PANNE_BLOQUANTE' && $e->httpStatus === 409);
    checkT('Maintien refusé : marquage conservé', (int) (ligneT($database, $a)['a_verifier'] ?? 0) === 1);

    // 4. Annulation possible pendant la panne ; le marquage reste comme trace
    $annulee = $reservations->traiterVerification($b, 'annuler', 'TECHNICIEN');
    checkT('Annulation pendant la panne -> ANNULEE', ($annulee['statut'] ?? null) === 'ANNULEE');
    checkT('Annulation : marquage conservé comme trace', (int) (ligneT($database, $b)['a_verifier'] ?? 0) === 1);
    checkT('Annulation : réservation retirée du tableau de bord', dansListe($reservationRepo, $b) === null);

    $e = refusT(fn () => $reservations->traiterVerification($b, 'ANNULER', 'TECHNICIEN'));
    checkT('Seconde annulation -> TRANSITION_INVALIDE 422', $e !== null && $e->reason === 'TRANSITION_INVALIDE');

    // 5. Après résolution : maintien accepté
    $incidents->changerEtat($idInc, 'EN_COURS', 'Prise en charge', T_TECHNICIEN, 'TECHNICIEN');
    $incidents->changerEtat($idInc, 'RESOLU', 'Carte graphique remplacée', T_TECHNICIEN, 'TECHNICIEN');

    $ligne = dansListe($reservationRepo, $c);
    checkT('Après résolution : réservation toujours listée, panne résolue', $ligne !== null && $ligne['panne_active'] === false);

    $maintenue = $reservations->traiterVerification($a, 'MAINTENIR', 'ADMIN');
    $apres = ligneT($database, $a);
    checkT('Maintien après résolution : marquage retiré, statut inchangé', (int) ($apres['a_verifier'] ?? 1) === 0 && ($apres['statut'] ?? '') === 'CONFIRMEE');
    checkT('Maintien : réservation retirée du tableau de bord', dansListe($reservationRepo, $a) === null);

    $e = refusT(fn () => $reservations->traiterVerification($a, 'MAINTENIR', 'TECHNICIEN'));
    checkT('Réservation plus marquée -> STATUT_INVALIDE 422', $e !== null && $e->reason === 'STATUT_INVALIDE');
} finally {
    if ($reservationsCreees !== []) {
        $database->delete('RESERVATION', ['id_reservation' => $reservationsCreees]);
    }
    if ($incidentsCrees !== []) {
        $database->delete('HISTORIQUE_INCIDENT', ['id_incident' => $incidentsCrees]);
        $database->delete('INCIDENT', ['id_incident' => $incidentsCrees]);
    }
    if ($aRestaurer !== []) {
        $database->update('RESERVATION', ['a_verifier' => 0], ['id_reservation' => $aRestaurer]);
    }
    echo PHP_EOL . "Bilan R3 traitement : $passed PASS / $failed FAIL" . PHP_EOL;
}

exit($failed === 0 ? 0 : 1);
