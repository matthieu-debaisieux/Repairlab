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
$badgeIncident = static fn (string $s): string => match ($s) {
    'OUVERT' => 'badge-hs',
    'EN_COURS' => 'badge-attention',
    'RESOLU' => 'badge-ok',
    default => 'badge-neutre',
};
$pageTitle = 'Incident #' . $id . ' — ' . (string) $incident['title'];
$activeNav = '';
require __DIR__ . '/layout/header.php';
?>

<div class="page-head">
    <h1>Incident #<?= $id ?> — <?= $e($incident['title']) ?></h1>
    <div class="actions">
        <span class="badge <?= $badgeIncident((string) $incident['status']) ?>"><?= $e($incident['status']) ?></span>
        <?php if (!empty($incident['blocking'])): ?>
            <span class="badge-panne">Panne bloquante</span>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($flashError)): ?>
    <p class="error" role="alert"><?= $e($flashError) ?></p>
<?php endif; ?>
<?php if (!empty($flashSuccess)): ?>
    <p class="success" role="status"><?= $e($flashSuccess) ?></p>
<?php endif; ?>

<div class="card">
    <dl class="details">
        <dt>Machine</dt>
        <dd><a href="/equipements/<?= (int) $incident['equipment_id'] ?>"><?= $e($incident['equipment']) ?></a></dd>
        <dt>État actuel</dt>
        <dd><span class="badge <?= $badgeIncident((string) $incident['status']) ?>"><?= $e($incident['status']) ?></span></dd>
        <dt>Panne bloquante (R3)</dt>
        <dd><?= !empty($incident['blocking']) ? '<span class="badge badge-hs">Oui</span>' : '<span class="badge badge-neutre">Non</span>' ?></dd>
        <dt>Nature</dt>
        <dd><?= !empty($incident['technical']) ? 'Technique' : 'Autre' ?></dd>
        <dt>Signalé par</dt>
        <dd><?= $e($incident['author']) ?> le <?= $e($incident['reported_at']) ?></dd>
        <?php if (!empty($incident['resolved_at'])): ?>
            <dt>Résolu / clôturé le</dt>
            <dd><?= $e($incident['resolved_at']) ?></dd>
        <?php endif; ?>
    </dl>
    <h3>Description</h3>
    <p><?= nl2br($e($incident['description'])) ?></p>
</div>

<?php if ($isStaff): ?>
    <h2>Actions technicien (R6 / R3)</h2>

    <div class="grid-2">
        <?php if (!empty($actions)): ?>
            <section class="card">
                <h3>Changer l'état</h3>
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
                    <div class="actions">
                        <button type="submit" class="btn">Appliquer la transition</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>

        <?php if (in_array((string) $incident['status'], ['OUVERT', 'EN_COURS'], true)): ?>
            <section class="card">
                <h3>Blocage de la machine (R3)</h3>
                <form class="box" method="post" action="/incidents/<?= $id ?>/bloquant">
                    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="bloquant" value="<?= !empty($incident['blocking']) ? '0' : '1' ?>">
                    <div class="actions">
                        <button type="submit" class="btn <?= !empty($incident['blocking']) ? 'btn-secondary' : 'btn-danger' ?>">
                            <?= !empty($incident['blocking']) ? 'Lever le blocage machine (R3)' : 'Déclarer en panne bloquante (R3)' ?>
                        </button>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </div>
<?php endif; ?>

<h2 id="interventions">Interventions</h2>
<?php
$incidentActif = in_array((string) $incident['status'], ['OUVERT', 'EN_COURS'], true);
$champ = static fn (mixed $v): string => ($v === null || trim((string) $v) === '')
    ? '<span class="vide">Non renseigné</span>'
    : nl2br($e($v));
?>
<?php if ($interventions === []): ?>
    <p class="vide">Aucune intervention pour le moment.</p>
<?php endif; ?>

<?php foreach ($interventions as $n => $iv): ?>
    <?php
    $idIv = (int) $iv['id'];
    $enCours = (string) $iv['status'] === 'EN_COURS';
    $noms = array_map(static fn (array $t): string => (string) $t['name'], $iv['technicians'] ?? []);
    $base = '/incidents/' . $id . '/interventions/' . $idIv;
    ?>
    <section class="intervention">
        <h3>Intervention n°<?= $n + 1 ?> <span class="badge <?= $enCours ? 'badge-attention' : 'badge-ok' ?>"><?= $enCours ? 'en cours' : 'terminée' ?></span></h3>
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
                <div class="actions">
                    <button type="submit" class="btn btn-secondary">Enregistrer le dossier</button>
                    <button type="submit" class="btn" formaction="<?= $e($base) ?>/terminer">Enregistrer et terminer l'intervention</button>
                </div>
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
        <div class="actions">
            <button type="submit" class="btn">Ouvrir une intervention</button>
        </div>
    </form>
<?php elseif ($isStaff): ?>
    <p class="vide">L'incident n'est plus actif : aucune nouvelle intervention possible.</p>
<?php endif; ?>

<h2>Historique des états (R6)</h2>
<?php if (empty($history)): ?>
    <p class="vide">Aucun changement enregistré.</p>
<?php else: ?>
    <div class="table-wrap">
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
                <td><span class="badge <?= $badgeIncident((string) $entry['to']) ?>"><?= $e($entry['to']) ?></span></td>
                <td><?= $e($entry['author']) ?></td>
                <td><?= $e($entry['reason'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/layout/footer.php'; ?>
