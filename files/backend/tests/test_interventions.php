<?php

declare(strict_types=1);

use App\Domain\IncidentRefuse;
use App\Repository\IncidentRepository;
use App\Repository\InterventionRepository;
use App\Service\IncidentService;
use App\Service\InterventionService;

/**
 * Interventions (socle) : ouverture sur un incident actif, dossier diagnostic / action / résultat de test,
 * participants (PARTICIPER), fin d'intervention. Le test crée ses lignes et les supprime à la fin.
 */
$database = require __DIR__ . '/bootstrap.php';

$incidentRepo = new IncidentRepository($database);
$incidents = new IncidentService($incidentRepo);
$service = new InterventionService(new InterventionRepository($database), $incidentRepo);

$passed = 0;
$failed = 0;

function checkI(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($details !== '' ? " ($details)" : '') . PHP_EOL;
}

function refusI(callable $action): ?IncidentRefuse
{
    try {
        $action();
    } catch (IncidentRefuse $e) {
        return $e;
    }

    return null;
}

const I_EQUIPEMENT = 3;   // Découpeuse laser
const I_ADHERENT = 3;
const I_TECHNICIEN = 2;

$idAdmin = (int) $database->get('UTILISATEUR', 'id_utilisateur', ['role' => 'ADMIN']);
$incidentsCrees = [];

echo "=== TESTS INTERVENTIONS : DIAGNOSTIC, ACTION, ÉTAT ===" . PHP_EOL . PHP_EOL;

try {
    $inc = $incidents->signaler(I_ADHERENT, I_EQUIPEMENT, 'Test interventions', 'Le laser ne s\'allume plus.', 'TECHNIQUE');
    $idInc = (int) $inc['id'];
    $incidentsCrees[] = $idInc;

    // 1. Droits et existence de l'incident
    $e = refusI(fn () => $service->ouvrir($idInc, null, I_ADHERENT, 'ADHERENT'));
    checkI('Ouverture par un adhérent -> ACCES_REFUSE 403', $e !== null && $e->reason === 'ACCES_REFUSE' && $e->httpStatus === 403);

    $e = refusI(fn () => $service->ouvrir(999999, null, I_TECHNICIEN, 'TECHNICIEN'));
    checkI('Incident inexistant -> INCIDENT_INTROUVABLE 404', $e !== null && $e->reason === 'INCIDENT_INTROUVABLE' && $e->httpStatus === 404);

    // 2. Ouverture sans diagnostic
    $iv = $service->ouvrir($idInc, '   ', I_TECHNICIEN, 'TECHNICIEN');
    $idIv = (int) $iv['id'];
    checkI('Ouverture -> EN_COURS, date de début, sans date de fin', ($iv['status'] ?? '') === 'EN_COURS' && !empty($iv['started_at']) && $iv['ended_at'] === null);
    checkI('Diagnostic vide enregistré comme non renseigné (NULL)', $iv['diagnostic'] === null);
    checkI('Technicien inscrit dans PARTICIPER', array_column($iv['technicians'], 'id') === [I_TECHNICIEN]);

    // 3. Terminer exige le diagnostic
    $e = refusI(fn () => $service->terminer($idInc, $idIv, I_TECHNICIEN, 'TECHNICIEN'));
    checkI('Fin sans diagnostic -> DIAGNOSTIC_REQUIS 422', $e !== null && $e->reason === 'DIAGNOSTIC_REQUIS' && $e->httpStatus === 422);

    // 4. Dossier : champ absent conservé, champ vide effacé, participants ajoutés
    $service->renseignerDossier($idInc, $idIv, 'Tube laser usé.', null, 'Test à faire', I_TECHNICIEN, 'TECHNICIEN');
    $iv = $service->renseignerDossier($idInc, $idIv, null, 'Tube laser remplacé.', '', $idAdmin, 'ADMIN');
    checkI('Champ absent : diagnostic conservé', ($iv['diagnostic'] ?? null) === 'Tube laser usé.');
    checkI('Champ renseigné : action enregistrée', ($iv['action'] ?? null) === 'Tube laser remplacé.');
    checkI('Champ vide : résultat de test effacé', $iv['test_result'] === null);
    $ids = array_column($iv['technicians'], 'id');
    sort($ids);
    $attendus = [I_TECHNICIEN, $idAdmin];
    sort($attendus);
    checkI('Second intervenant ajouté aux participants', $ids === $attendus, 'ids=' . implode(',', $ids));

    $e = refusI(fn () => $service->renseignerDossier($idInc, $idIv, str_repeat('x', 5001), null, null, I_TECHNICIEN, 'TECHNICIEN'));
    checkI('Texte trop long -> VALIDATION_ERROR 422', $e !== null && $e->reason === 'VALIDATION_ERROR');

    $e = refusI(fn () => $service->renseignerDossier($idInc, $idIv, 'x', null, null, I_ADHERENT, 'ADHERENT'));
    checkI('Dossier modifié par un adhérent -> ACCES_REFUSE', $e !== null && $e->reason === 'ACCES_REFUSE');

    // 5. Une intervention n'est accessible que par l'adresse de son propre incident
    $e = refusI(fn () => $service->terminer(1, $idIv, I_TECHNICIEN, 'TECHNICIEN'));
    checkI('Intervention d\'un autre incident -> INTERVENTION_INTROUVABLE 404', $e !== null && $e->reason === 'INTERVENTION_INTROUVABLE' && $e->httpStatus === 404);

    // 6. Fin de l'intervention, puis lecture seule
    $fin = $service->terminer($idInc, $idIv, I_TECHNICIEN, 'TECHNICIEN');
    checkI('Fin -> TERMINEE avec date de fin', ($fin['status'] ?? '') === 'TERMINEE' && !empty($fin['ended_at']));

    $e = refusI(fn () => $service->renseignerDossier($idInc, $idIv, 'Modif', null, null, I_TECHNICIEN, 'TECHNICIEN'));
    checkI('Dossier d\'une intervention terminée -> INTERVENTION_TERMINEE 422', $e !== null && $e->reason === 'INTERVENTION_TERMINEE' && $e->httpStatus === 422);
    $e = refusI(fn () => $service->terminer($idInc, $idIv, I_TECHNICIEN, 'TECHNICIEN'));
    checkI('Seconde fin -> INTERVENTION_TERMINEE', $e !== null && $e->reason === 'INTERVENTION_TERMINEE');

    // 7. Plusieurs interventions par incident, et compteurs de la vue v_incidents_suivi
    $iv2 = $service->ouvrir($idInc, 'Contrôle après remplacement', I_TECHNICIEN, 'TECHNICIEN');
    $liste = $service->listerPourIncident($idInc);
    checkI('Deux interventions listées dans l\'ordre', count($liste) === 2 && (int) $liste[0]['id'] === $idIv);
    $suivi = $database->get('v_incidents_suivi', ['nb_interventions', 'interventions_en_cours'], ['id_incident' => $idInc]);
    checkI('Vue v_incidents_suivi : 2 interventions dont 1 en cours', (int) ($suivi['nb_interventions'] ?? 0) === 2 && (int) ($suivi['interventions_en_cours'] ?? 0) === 1);

    // Les retours à la ligne CRLF des navigateurs comptent pour un caractère
    $texte = str_repeat("ab\r\n", 1250); // 5000 caractères envoyés, 3750 après normalisation
    $e = refusI(fn () => $service->renseignerDossier($idInc, (int) $iv2['id'], null, $texte, null, I_TECHNICIEN, 'TECHNICIEN'));
    checkI('CRLF normalisé : texte de 1250 lignes accepté', $e === null);

    // 8. L'incident ne peut être résolu tant qu'une intervention est en cours
    $incidents->changerEtat($idInc, 'EN_COURS', 'Prise en charge', I_TECHNICIEN, 'TECHNICIEN');
    $e = refusI(fn () => $incidents->changerEtat($idInc, 'RESOLU', 'Réparé', I_TECHNICIEN, 'TECHNICIEN'));
    checkI('RESOLU avec une intervention en cours -> INTERVENTIONS_EN_COURS 422', $e !== null && $e->reason === 'INTERVENTIONS_EN_COURS' && $e->httpStatus === 422);
    $service->terminer($idInc, (int) $iv2['id'], I_TECHNICIEN, 'TECHNICIEN');

    // 9. Pas de nouvelle intervention sur un incident qui n'est plus actif
    $incidents->changerEtat($idInc, 'RESOLU', 'Réparé', I_TECHNICIEN, 'TECHNICIEN');
    $e = refusI(fn () => $service->ouvrir($idInc, null, I_TECHNICIEN, 'TECHNICIEN'));
    checkI('Incident RESOLU -> INCIDENT_CLOS 422', $e !== null && $e->reason === 'INCIDENT_CLOS' && $e->httpStatus === 422);
} finally {
    if ($incidentsCrees !== []) {
        // PARTICIPER est supprimé en cascade avec les interventions.
        $database->delete('INTERVENTION', ['id_incident' => $incidentsCrees]);
        $database->delete('HISTORIQUE_INCIDENT', ['id_incident' => $incidentsCrees]);
        $database->delete('INCIDENT', ['id_incident' => $incidentsCrees]);
    }
    echo PHP_EOL . "Bilan interventions : $passed PASS / $failed FAIL" . PHP_EOL;
}

exit($failed === 0 ? 0 : 1);
