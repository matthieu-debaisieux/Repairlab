<?php
    /** @var array $equipment */
    /** @var array $slots */
    /** @var ?array $user */
    /** @var string $csrf */
    /** @var ?string $flashError */
    /** @var ?string $flashSuccess */
    $flashError = $flashError ?? null;
    $flashSuccess = $flashSuccess ?? null;
    $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $panneBloquante = (int) ($equipment['a_panne_bloquante'] ?? 0) === 1;
    $incidentsActifs = (int) ($equipment['incidents_actifs'] ?? 0);
?>
<?php
$equipmentStatus = (string) ($equipment['status'] ?? '');
$isHs = strtoupper($equipmentStatus) === 'HORS_SERVICE';
$statusLabel = match (strtoupper($equipmentStatus)) {
    'EN_SERVICE' => 'En service',
    'HORS_SERVICE' => 'Hors service',
    default => $equipmentStatus,
};
$pageTitle = (string) ($equipment['name'] ?? 'Équipement');
$activeNav = 'catalogue';
require __DIR__ . '/layout/header.php';
?>

<a class="back" href="/equipements">&larr; Retour au catalogue</a>

<div class="page-head">
    <h1><?= $e($equipment['name']) ?></h1>
    <div class="actions">
        <span class="badge <?= $isHs ? 'badge-hs' : 'badge-ok' ?>"><?= $e($statusLabel) ?></span>
        <?php if ($panneBloquante): ?>
            <span class="badge-panne" title="Un incident bloquant est ouvert ou en cours sur cet équipement">Panne bloquante</span>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($flashError)): ?>
    <p class="error" role="alert"><?= $e($flashError) ?></p>
<?php endif; ?>
<?php if (!empty($flashSuccess)): ?>
    <p class="success" role="status"><?= $e($flashSuccess) ?></p>
<?php endif; ?>

<section class="card">
    <dl class="details">
        <dt>Catégorie</dt>
        <dd><?= $e($equipment['category'] ?? '') ?></dd>
        <dt>Localisation</dt>
        <dd><?= $e($equipment['localisation'] ?? '') ?></dd>
        <dt>Statut technique</dt>
        <dd>
            <span class="badge <?= $isHs ? 'badge-hs' : 'badge-ok' ?>"><?= $e($statusLabel) ?></span>
            <?php if ($panneBloquante): ?>
                <span class="badge-panne" title="Un incident bloquant est ouvert ou en cours sur cet équipement">Panne bloquante</span>
            <?php endif; ?>
        </dd>
        <dt>Incidents actifs</dt>
        <dd><?= $e($incidentsActifs) ?></dd>
    </dl>
</section>

<div class="grid-2">
    <section class="card">
        <h2>Réserver cette machine</h2>
        <?php if ($user === null): ?>
            <p><a href="/login">Connectez-vous</a> pour réserver.</p>
        <?php else: ?>
            <form class="reserver" method="post" action="/reservations">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="equipmentId" value="<?= (int) $equipment['id'] ?>">
                <label>Début
                    <input type="datetime-local" name="debut" required>
                </label>
                <label>Fin
                    <input type="datetime-local" name="fin" required>
                </label>
                <div class="actions">
                    <button type="submit">Réserver</button>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2 id="signaler">Signaler un problème</h2>
        <?php if ($user === null): ?>
            <p><a href="/login">Connectez-vous</a> pour signaler un problème sur cette machine.</p>
        <?php else: ?>
            <form class="signaler" method="post" action="/incidents">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="equipmentId" value="<?= (int) $equipment['id'] ?>">
                <label>Titre
                    <input type="text" name="titre" maxlength="150" required placeholder="Ex. : buse bouchée">
                </label>
                <label>Description
                    <textarea name="description" maxlength="5000" required placeholder="Ce que vous avez constaté, quand, et ce que vous avez déjà essayé."></textarea>
                </label>
                <fieldset class="choices">
                    <legend>Nature du problème</legend>
                    <label class="choice"><input type="radio" name="nature" value="TECHNIQUE" checked> Panne technique</label>
                    <label class="choice"><input type="radio" name="nature" value="AUTRE"> Autre (propreté, consommable…)</label>
                </fieldset>
                <div class="actions">
                    <button type="submit">Signaler l'incident</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
</div>

<h2>Créneaux déjà réservés</h2>
<?php if ($slots === []): ?>
    <p class="vide">Aucun créneau réservé à venir.</p>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Début</th><th>Fin</th></tr></thead>
            <tbody>
            <?php foreach ($slots as $slot): ?>
                <tr><td><?= $e($slot['start']) ?></td><td><?= $e($slot['end']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/layout/footer.php'; ?>
