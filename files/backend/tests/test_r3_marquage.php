<?php

declare(strict_types=1);

use App\Repository\IncidentRepository;
use App\Service\IncidentService;

/**
 * R3 : quand un incident devient bloquant, les réservations à venir de la machine sont marquées « à vérifier ».
 * Décision d'équipe : le marquage n'est jamais effacé automatiquement (levée du blocage, résolution).
 * Le test crée ses propres lignes et remet la base dans son état d'origine.
 */
$database = require __DIR__ . '/bootstrap.php';

$repo = new IncidentRepository($database);
$service = new IncidentService($repo);

$passed = 0;
$failed = 0;

function checkR3(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($details !== '' ? " ($details)" : '') . PHP_EOL;
}

const R3_EQUIPEMENT = 4;   // Poste de soudure n°1 : aucun incident dans le jeu d'essai
const R3_ADHERENT = 3;
const R3_TECHNICIEN = 2;

/** Insère une réservation directement (sans la procédure, qui refuserait sur une machine bloquée). */
function reservationTest($database, string $statut, string $debut, string $fin): int
{
    $database->insert('RESERVATION', [
        'date_debut' => $debut,
        'date_fin' => $fin,
        'statut' => $statut,
        'a_verifier' => 0,
        'id_utilisateur' => R3_ADHERENT,
        'id_equipement' => R3_EQUIPEMENT,
    ]);

    return (int) $database->id();
}

function aVerifier($database, int $idReservation): bool
{
    return (int) $database->get('RESERVATION', 'a_verifier', ['id_reservation' => $idReservation]) === 1;
}

$jour = static fn (int $decalage, string $heure): string => date('Y-m-d', strtotime("$decalage day")) . " $heure";

// État d'origine des réservations déjà présentes sur la machine, restauré à la fin.
$avant = $database->select('RESERVATION', ['id_reservation', 'a_verifier'], ['id_equipement' => R3_EQUIPEMENT]);
$avant = is_array($avant) ? $avant : [];

$reservationsCreees = [];
$incidentsCrees = [];

echo "=== TESTS R3 : MARQUAGE « À VÉRIFIER » DES RÉSERVATIONS ===" . PHP_EOL . PHP_EOL;

try {
    $futureConfirmee = reservationTest($database, 'CONFIRMEE', $jour(10, '09:00:00'), $jour(10, '10:00:00'));
    $futureDemandee = reservationTest($database, 'DEMANDEE', $jour(11, '09:00:00'), $jour(11, '10:00:00'));
    $passee = reservationTest($database, 'CONFIRMEE', $jour(-10, '09:00:00'), $jour(-10, '10:00:00'));
    $annulee = reservationTest($database, 'ANNULEE', $jour(12, '09:00:00'), $jour(12, '10:00:00'));
    array_push($reservationsCreees, $futureConfirmee, $futureDemandee, $passee, $annulee);

    $inc = $service->signaler(R3_ADHERENT, R3_EQUIPEMENT, 'Test R3 marquage', 'Le fer ne chauffe plus.', 'TECHNIQUE');
    $idInc = (int) $inc['id'];
    $incidentsCrees[] = $idInc;

    // 1. Un incident non bloquant ne marque rien.
    checkR3('Incident non bloquant : aucune réservation marquée', !aVerifier($database, $futureConfirmee) && !aVerifier($database, $futureDemandee));

    // 2. Qualification bloquante : seules les réservations à venir et actives sont marquées.
    // Réservations actives à venir déjà présentes sur la machine (hors celles du test) : elles seront aussi marquées.
    $dejaPresentes = (int) $database->count('RESERVATION', [
        'id_equipement' => R3_EQUIPEMENT,
        'statut' => ['DEMANDEE', 'CONFIRMEE'],
        'date_fin[>]' => date('Y-m-d H:i:s'),
        'a_verifier' => 0,
        'id_reservation[!]' => $reservationsCreees,
    ]);
    $attendu = 2 + $dejaPresentes;

    $bloque = $service->definirBloquant($idInc, true, 'TECHNICIEN');
    checkR3("Qualification bloquante : $attendu réservation(s) marquée(s)", ($bloque['marked_reservations'] ?? null) === $attendu, 'marquees=' . var_export($bloque['marked_reservations'] ?? null, true));
    checkR3('Réservation CONFIRMEE à venir marquée', aVerifier($database, $futureConfirmee));
    checkR3('Réservation DEMANDEE à venir marquée', aVerifier($database, $futureDemandee));
    checkR3('Réservation passée non marquée', !aVerifier($database, $passee));
    checkR3('Réservation ANNULEE non marquée', !aVerifier($database, $annulee));

    // 3. Levée du blocage : le marquage reste (décision d'équipe).
    $leve = $service->definirBloquant($idInc, false, 'TECHNICIEN');
    checkR3('Levée du blocage : aucun nouveau marquage', ($leve['marked_reservations'] ?? null) === 0);
    checkR3('Levée du blocage : le marquage n\'est pas effacé', aVerifier($database, $futureConfirmee) && aVerifier($database, $futureDemandee));

    // 4. Nouvelle qualification : seules les réservations non encore marquées sont comptées.
    $nouvelle = reservationTest($database, 'CONFIRMEE', $jour(13, '09:00:00'), $jour(13, '10:00:00'));
    $reservationsCreees[] = $nouvelle;
    $rebloque = $service->definirBloquant($idInc, true, 'TECHNICIEN');
    checkR3('Requalification : seule la nouvelle réservation est comptée', ($rebloque['marked_reservations'] ?? null) === 1);
    checkR3('Requalification : nouvelle réservation marquée', aVerifier($database, $nouvelle));

    // 5. Résolution : le marquage n'est pas effacé.
    $service->changerEtat($idInc, 'EN_COURS', 'Prise en charge', R3_TECHNICIEN, 'TECHNICIEN');
    $service->changerEtat($idInc, 'RESOLU', 'Panne réparée', R3_TECHNICIEN, 'TECHNICIEN');
    checkR3('Résolution : le marquage n\'est pas effacé', aVerifier($database, $futureConfirmee) && aVerifier($database, $nouvelle));

    // 6. Réouverture d'un incident resté bloquant : les nouvelles réservations sont marquées.
    $apresResolution = reservationTest($database, 'CONFIRMEE', $jour(14, '09:00:00'), $jour(14, '10:00:00'));
    $reservationsCreees[] = $apresResolution;
    $service->changerEtat($idInc, 'OUVERT', 'La panne est revenue', R3_TECHNICIEN, 'TECHNICIEN');
    checkR3('Réouverture d\'un incident bloquant : nouvelle réservation marquée', aVerifier($database, $apresResolution));
} finally {
    if ($reservationsCreees !== []) {
        $database->delete('RESERVATION', ['id_reservation' => $reservationsCreees]);
    }
    if ($incidentsCrees !== []) {
        $database->delete('HISTORIQUE_INCIDENT', ['id_incident' => $incidentsCrees]);
        $database->delete('INCIDENT', ['id_incident' => $incidentsCrees]);
    }
    foreach ($avant as $ligne) {
        $database->update('RESERVATION', ['a_verifier' => $ligne['a_verifier']], ['id_reservation' => $ligne['id_reservation']]);
    }
    echo PHP_EOL . "Bilan R3 marquage : $passed PASS / $failed FAIL" . PHP_EOL;
}

exit($failed === 0 ? 0 : 1);
