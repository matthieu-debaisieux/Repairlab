<?php
/** @var array<string, mixed> $incident */
/** @var array<int, array<string, mixed>> $history */
/** @var array<int, string> $actions */
/** @var array<int, array<string, mixed>> $interventions */
/** @var array<string, mixed> $user */
/** @var string $csrf */
/** @var ?string $flashError */
/** @var ?string $flashSuccess */

$flashError = $flashError ?? null;
$flashSuccess = $flashSuccess ?? null;
$interventions = $interventions ?? [];
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$id = (int) $incident['id'];
$isStaff = in_array((string) ($user['role'] ?? ''), ['TECHNICIEN', 'ADMIN'], true);
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Incident #<?= $id ?> — <?= $e($incident['title']) ?></title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 960px; margin: 2rem auto; padding: 0 1rem; line-height: 1.5; }
        nav { display: flex; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap; }
        form.box { display: grid; gap: .75rem; max-width: 480px; padding: 1rem; border: 1px solid #ccc; border-radius: .5rem; margin-bottom: 1rem; }
        input, select, textarea, button { padding: .6rem .8rem; font: inherit; }
        textarea { min-height: 4.5rem; resize: vertical; }
        .intervention { border: 1px solid #ccc; border-radius: .5rem; padding: 1rem; margin-bottom: 1rem; }
        .intervention h3 { margin-top: 0; }
        .intervention dl { display: grid; grid-template-columns: max-content 1fr; gap: .35rem 1rem; }
        .intervention dt { font-weight: 600; }
        .intervention dd { margin: 0; }
        .vide { color: #6b7280; font-style: italic; }
        .inline { display: inline; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { border-bottom: 1px solid #ddd; padding: .65rem; text-align: left; }
        .error { padding: .75rem; border: 1px solid #b00020; color: #b00020; border-radius: .25rem; }
        .success { padding: .75rem; border: 1px solid #1b6e2d; color: #1b6e2d; border-radius: .25rem; }
    </style>
</head>
<body>
<nav>
    <a href="/equipements">Catalogue</a>
    <a href="/mon-espace">Espace personnel</a>
    <a href="/technicien">Tableau de bord technicien</a>
</nav>

<h1>Incident #<?= $id ?> — <?= $e($incident['title']) ?></h1>

<?php if (!empty($flashError)): ?>
    <p class="error" role="alert"><?= $e($flashError) ?></p>
<?php endif; ?>
<?php if (!empty($flashSuccess)): ?>
    <p class="success" role="status"><?= $e($flashSuccess) ?></p>
<?php endif; ?>

<ul>
    <li>Machine : <a href="/equipements/<?= (int) $incident['equipment_id'] ?>"><?= $e($incident['equipment']) ?></a></li>
    <li>État actuel : <strong><?= $e($incident['status']) ?></strong></li>
    <li>Panne bloquante (R3) : <strong><?= !empty($incident['blocking']) ? 'Oui' : 'Non' ?></strong></li>
    <li>Nature : <?= !empty($incident['technical']) ? 'Technique' : 'Autre' ?></li>
    <li>Signalé par : <?= $e($incident['author']) ?> le <?= $e($incident['reported_at']) ?></li>
    <?php if (!empty($incident['resolved_at'])): ?>
        <li>Résolu / clôturé le : <?= $e($incident['resolved_at']) ?></li>
    <?php endif; ?>
</ul>

<p><?= nl2br($e($incident['description'])) ?></p>

<?php if ($isStaff): ?>
    <h2>Actions technicien (R6 / R3)</h2>

    <?php if (!empty($actions)): ?>
        <form class="box" method="post" action="/incidents/<?= $id ?>/transition">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <label>
                Nouvel état
                <select name="nouvelEtat" required>
                    <?php foreach ($actions as $action): ?>
                        <option value="<?= $e($action) ?>"><?= $e($action) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                Motif (obligatoire pour une réouverture vers OUVERT)
                <input type="text" name="motif" maxlength="255" placeholder="Ex. Panne réapparue après redémarrage">
            </label>
            <button type="submit">Appliquer la transition</button>
        </form>
    <?php endif; ?>

    <?php if (in_array((string) $incident['status'], ['OUVERT', 'EN_COURS'], true)): ?>
        <form class="box" method="post" action="/incidents/<?= $id ?>/bloquant">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="bloquant" value="<?= !empty($incident['blocking']) ? '0' : '1' ?>">
            <button type="submit">
                <?= !empty($incident['blocking']) ? 'Lever le blocage machine (R3)' : 'Déclarer en panne bloquante (R3)' ?>
            </button>
        </form>
    <?php endif; ?>
<?php endif; ?>

<h2 id="interventions">Interventions</h2>
<?php
$incidentActif = in_array((string) $incident['status'], ['OUVERT', 'EN_COURS'], true);
$champ = static fn (mixed $v): string => ($v === null || trim((string) $v) === '')
    ? '<span class="vide">Non renseigné</span>'
    : nl2br($e($v));
?>
<?php if ($interventions === []): ?>
    <p>Aucune intervention pour le moment.</p>
<?php endif; ?>

<?php foreach ($interventions as $n => $iv): ?>
    <?php
    $idIv = (int) $iv['id'];
    $enCours = (string) $iv['status'] === 'EN_COURS';
    $noms = array_map(static fn (array $t): string => (string) $t['name'], $iv['technicians'] ?? []);
    $base = '/incidents/' . $id . '/interventions/' . $idIv;
    ?>
    <section class="intervention">
        <h3>Intervention n°<?= $n + 1 ?> — <?= $enCours ? 'en cours' : 'terminée' ?></h3>
        <dl>
            <dt>Début</dt><dd><?= $e($iv['started_at']) ?></dd>
            <dt>Fin</dt><dd><?= $iv['ended_at'] !== null ? $e($iv['ended_at']) : '<span class="vide">—</span>' ?></dd>
            <dt>Techniciens</dt><dd><?= $noms === [] ? '<span class="vide">—</span>' : $e(implode(', ', $noms)) ?></dd>
            <?php if (!($isStaff && $enCours)): ?>
                <dt>Diagnostic</dt><dd><?= $champ($iv['diagnostic']) ?></dd>
                <dt>Action</dt><dd><?= $champ($iv['action']) ?></dd>
                <dt>Résultat de test</dt><dd><?= $champ($iv['test_result']) ?></dd>
            <?php endif; ?>
        </dl>

        <?php if ($isStaff && $enCours): ?>
            <form class="box" method="post" action="<?= $e($base) ?>">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                <label>Diagnostic
                    <textarea name="diagnostic" maxlength="5000"><?= $e($iv['diagnostic'] ?? '') ?></textarea>
                </label>
                <label>Action effectuée
                    <textarea name="action" maxlength="5000"><?= $e($iv['action'] ?? '') ?></textarea>
                </label>
                <label>Résultat de test
                    <textarea name="resultatTest" maxlength="5000"><?= $e($iv['test_result'] ?? '') ?></textarea>
                </label>
                <button type="submit">Enregistrer le dossier</button>
                <button type="submit" formaction="<?= $e($base) ?>/terminer">Enregistrer et terminer l'intervention</button>
                <small>Le diagnostic est obligatoire pour terminer l'intervention.</small>
            </form>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

<?php if ($isStaff && $incidentActif): ?>
    <form class="box" method="post" action="/incidents/<?= $id ?>/interventions">
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <label>Premier diagnostic (facultatif)
            <textarea name="diagnostic" maxlength="5000" placeholder="Ce que vous constatez en prenant en charge la machine."></textarea>
        </label>
        <button type="submit">Ouvrir une intervention</button>
    </form>
<?php elseif ($isStaff): ?>
    <p class="vide">L'incident n'est plus actif : aucune nouvelle intervention possible.</p>
<?php endif; ?>

<h2>Historique des états (R6)</h2>
<?php if (empty($history)): ?>
    <p>Aucun changement enregistré.</p>
<?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Ancien état</th>
                <th>Nouvel état</th>
                <th>Auteur</th>
                <th>Motif</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($history as $entry): ?>
            <tr>
                <td><?= $e($entry['at']) ?></td>
                <td><?= $e($entry['from'] ?? '—') ?></td>
                <td><?= $e($entry['to']) ?></td>
                <td><?= $e($entry['author']) ?></td>
                <td><?= $e($entry['reason'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</body>
</html>