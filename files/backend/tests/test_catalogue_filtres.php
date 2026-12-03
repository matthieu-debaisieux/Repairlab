<?php

declare(strict_types=1);

use App\Repository\EquipmentRepository;
use App\Service\EquipmentService;

$database = require __DIR__ . '/bootstrap.php';

$repo    = new EquipmentRepository($database);
$service = new EquipmentService($repo);

$passed = 0;
$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    $tag = $ok ? '[OK]   ' : '[ECHEC]';
    echo "{$tag} {$label}" . ($detail !== '' ? " -> {$detail}" : '') . PHP_EOL;
}

echo '=== DÉBUT DES TESTS : RECHERCHE & FILTRES DU CATALOGUE ===' . PHP_EOL . PHP_EOL;

$idsEquipementsTest = [];
$idCategorieTest    = null;
$idsIncidentsTest   = [];

try {
    // 1. Setup : catégorie + 3 équipements de test (dont 1 masqué)
    $database->insert('CATEGORIE_EQUIPEMENT', [
        'libelle' => 'Categorie Test Filtre',
    ]);
    $idCategorieTest = (int) $database->id();

    $database->insert('EQUIPEMENT', [
        'nom'              => 'Imprimante Laser AlphaTest',
        'statut_technique' => 'EN_SERVICE',
        'localisation'     => 'Zone A - FabLab',
        'controle_requis'  => 0,
        'visible_public'   => 1,
        'id_categorie'     => $idCategorieTest,
    ]);
    $idsEquipementsTest[] = (int) $database->id();

    $database->insert('EQUIPEMENT', [
        'nom'              => 'Decoupeuse Laser BetaTest',
        'statut_technique' => 'HORS_SERVICE',
        'localisation'     => 'Zone B - Atelier',
        'controle_requis'  => 1,
        'visible_public'   => 1,
        'id_categorie'     => $idCategorieTest,
    ]);
    $idsEquipementsTest[] = (int) $database->id();

    $database->insert('EQUIPEMENT', [
        'nom'              => 'Imprimante Cachee GammaTest',
        'statut_technique' => 'EN_SERVICE',
        'localisation'     => 'Reserve',
        'controle_requis'  => 0,
        'visible_public'   => 0,
        'id_categorie'     => $idCategorieTest,
    ]);
    $idsEquipementsTest[] = (int) $database->id();

    // TEST 1 : Sans filtre -> retourne au moins les 2 visibles, jamais le masqué
    $all  = $service->list();
    $noms = array_column($all, 'name');
    check(
        'Test 1 - Liste sans filtre (visibles uniquement)',
        in_array('Imprimante Laser AlphaTest', $noms, true)
        && in_array('Decoupeuse Laser BetaTest', $noms, true)
        && !in_array('Imprimante Cachee GammaTest', $noms, true),
        count($all) . ' équipement(s) retourné(s)'
    );

    // TEST 2 : Recherche par mot-clé partiel (q = "AlphaTest")
    $resQ  = $service->list(['q' => 'AlphaTest']);
    $nomsQ = array_column($resQ, 'name');
    check(
        'Test 2 - Recherche mot-clé q="AlphaTest"',
        count($resQ) === 1 && $nomsQ[0] === 'Imprimante Laser AlphaTest',
        implode(', ', $nomsQ)
    );

    // TEST 3 : Recherche sur la localisation (q = "Zone B")
    $resLoc  = $service->list(['q' => 'Zone B']);
    $nomsLoc = array_column($resLoc, 'name');
    check(
        'Test 3 - Recherche localisation q="Zone B"',
        in_array('Decoupeuse Laser BetaTest', $nomsLoc, true)
        && !in_array('Imprimante Laser AlphaTest', $nomsLoc, true),
        implode(', ', $nomsLoc)
    );

    // TEST 4 : Filtre par catégorie (category = "Categorie Test Filtre")
    $resCat  = $service->list(['category' => 'Categorie Test Filtre']);
    $nomsCat = array_column($resCat, 'name');
    check(
        'Test 4 - Filtre par catégorie',
        count($resCat) === 2
        && in_array('Imprimante Laser AlphaTest', $nomsCat, true)
        && in_array('Decoupeuse Laser BetaTest', $nomsCat, true),
        implode(', ', $nomsCat)
    );

    // TEST 5 : Filtre par statut technique (status = "HORS_SERVICE")
    $resStat  = $service->list(['category' => 'Categorie Test Filtre', 'status' => 'HORS_SERVICE']);
    $nomsStat = array_column($resStat, 'name');
    check(
        'Test 5 - Combinaison catégorie + status="HORS_SERVICE"',
        count($resStat) === 1 && $nomsStat[0] === 'Decoupeuse Laser BetaTest',
        implode(', ', $nomsStat)
    );

    // TEST 6 : Recherche combinée (q="Laser" + status="EN_SERVICE")
    $resCombo  = $service->list(['q' => 'Laser', 'status' => 'EN_SERVICE']);
    $nomsCombo = array_column($resCombo, 'name');
    check(
        'Test 6 - Combinaison q="Laser" + status="EN_SERVICE"',
        in_array('Imprimante Laser AlphaTest', $nomsCombo, true)
        && !in_array('Decoupeuse Laser BetaTest', $nomsCombo, true),
        implode(', ', $nomsCombo)
    );

    // TEST 7 : Aucun résultat -> tableau vide []
    $resVide = $service->list(['q' => 'EquipementInexistantXYZ999']);
    check(
        'Test 7 - Aucun résultat renvoie []',
        $resVide === [],
        'count=' . count($resVide)
    );

    // TEST 8 : Équipement masqué (visible_public = 0) jamais exposé même avec son nom exact
    $resHidden = $service->list(['q' => 'GammaTest']);
    check(
        'Test 8 - Équipement visible_public=0 masqué',
        $resHidden === [],
        'count=' . count($resHidden)
    );

    // TEST 9 : Badge « Panne bloquante » — champs a_panne_bloquante / incidents_actifs (vue SQL)
    $idBeta  = $idsEquipementsTest[1];
    $idAlpha = $idsEquipementsTest[0];
    $idUtilisateur = (int) $database->get('UTILISATEUR', 'id_utilisateur', ['ORDER' => ['id_utilisateur' => 'ASC']]);

    $database->insert('INCIDENT', [
        'titre'          => 'Incident bloquant test catalogue',
        'description'    => 'Créé par test_catalogue_filtres.php',
        'statut'         => 'OUVERT',
        'est_technique'  => 1,
        'est_bloquant'   => 1,
        'id_equipement'  => $idBeta,
        'id_utilisateur' => $idUtilisateur,
    ]);
    $idsIncidentsTest[] = (int) $database->id();

    $database->insert('INCIDENT', [
        'titre'          => 'Incident non bloquant test catalogue',
        'description'    => 'Créé par test_catalogue_filtres.php',
        'statut'         => 'EN_COURS',
        'est_technique'  => 1,
        'est_bloquant'   => 0,
        'id_equipement'  => $idAlpha,
        'id_utilisateur' => $idUtilisateur,
    ]);
    $idsIncidentsTest[] = (int) $database->id();

    $parNom = [];
    foreach ($service->list(['category' => 'Categorie Test Filtre']) as $ligne) {
        $parNom[$ligne['name']] = $ligne;
    }
    $beta  = $parNom['Decoupeuse Laser BetaTest'] ?? [];
    $alpha = $parNom['Imprimante Laser AlphaTest'] ?? [];
    check(
        'Test 9a - Liste : panne bloquante signalée sur BetaTest (1 incident actif)',
        (int) ($beta['a_panne_bloquante'] ?? -1) === 1 && (int) ($beta['incidents_actifs'] ?? -1) === 1,
        'a_panne_bloquante=' . ($beta['a_panne_bloquante'] ?? 'absent') . ', incidents_actifs=' . ($beta['incidents_actifs'] ?? 'absent')
    );
    check(
        'Test 9b - Liste : incident non bloquant -> pas de panne bloquante sur AlphaTest',
        (int) ($alpha['a_panne_bloquante'] ?? -1) === 0 && (int) ($alpha['incidents_actifs'] ?? -1) === 1,
        'a_panne_bloquante=' . ($alpha['a_panne_bloquante'] ?? 'absent') . ', incidents_actifs=' . ($alpha['incidents_actifs'] ?? 'absent')
    );

    $ficheBeta  = $service->get($idBeta) ?? [];
    $ficheAlpha = $service->get($idAlpha) ?? [];
    check(
        'Test 9c - Fiche : a_panne_bloquante / incidents_actifs disponibles',
        ($ficheBeta['a_panne_bloquante'] ?? null) === 1 && ($ficheBeta['incidents_actifs'] ?? null) === 1
        && ($ficheAlpha['a_panne_bloquante'] ?? null) === 0 && array_key_exists('reservations_a_venir', $ficheAlpha),
        'beta=' . json_encode($ficheBeta['a_panne_bloquante'] ?? null) . ', alpha=' . json_encode($ficheAlpha['a_panne_bloquante'] ?? null)
    );

    // Un incident résolu ne compte plus
    $database->update('INCIDENT', ['statut' => 'RESOLU', 'date_resolution' => date('Y-m-d H:i:s')], ['id_incident' => $idsIncidentsTest[0]]);
    $ficheBetaResolu = $service->get($idBeta) ?? [];
    check(
        'Test 9d - Incident bloquant résolu -> plus de panne bloquante',
        ($ficheBetaResolu['a_panne_bloquante'] ?? null) === 0 && ($ficheBetaResolu['incidents_actifs'] ?? null) === 0,
        'a_panne_bloquante=' . json_encode($ficheBetaResolu['a_panne_bloquante'] ?? null)
    );
} finally {
    if ($idsIncidentsTest !== []) {
        $database->delete('HISTORIQUE_INCIDENT', ['id_incident' => $idsIncidentsTest]);
        $database->delete('INCIDENT', ['id_incident' => $idsIncidentsTest]);
    }
    if ($idsEquipementsTest !== []) {
        $database->delete('EQUIPEMENT', ['id_equipement' => $idsEquipementsTest]);
    }
    if ($idCategorieTest !== null) {
        $database->delete('CATEGORIE_EQUIPEMENT', ['id_categorie' => $idCategorieTest]);
    }
    echo PHP_EOL . '[CLEANUP] Données de test catalogue supprimées.' . PHP_EOL;
    echo PHP_EOL . "Bilan catalogue : {$passed} PASS / {$failed} FAIL" . PHP_EOL;
}

exit($failed === 0 ? 0 : 1);
