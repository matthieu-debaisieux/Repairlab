<?php
/** @var array<int, array<string, mixed>> $equipment */
/** @var array{q?: string, category?: string, status?: string} $filters */
/** @var array<int, array<string, mixed>> $categories */
/** @var ?string $error */
/** @var ?string $flashError */
/** @var ?string $flashSuccess */

$filters = $filters ?? ['q' => '', 'category' => '', 'status' => ''];
$categories = $categories ?? [];
$error = $error ?? null;
$flashError = $flashError ?? null;
$flashSuccess = $flashSuccess ?? null;
$qValue = (string) ($filters['q'] ?? '');
$categoryValue = (string) ($filters['category'] ?? '');
$statusValue = strtoupper((string) ($filters['status'] ?? ''));

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php
$pageTitle = 'Catalogue des équipements';
$activeNav = 'catalogue';
require __DIR__ . '/layout/header.php';
?>

<div class="page-head">
    <h1>Catalogue des équipements</h1>
</div>

<?php if ($error !== null): ?>
    <p class="error" role="alert"><?= $e($error) ?></p>
<?php endif; ?>

<?php if (!empty($flashError)): ?>
    <p class="error" role="alert"><?= $e($flashError) ?></p>
<?php endif; ?>

<?php if (!empty($flashSuccess)): ?>
    <p class="success" role="status"><?= $e($flashSuccess) ?></p>
<?php endif; ?>

<form class="filters" method="get" action="/equipements">
    <label>
        Recherche (nom, lieu)
        <input type="search" name="q" value="<?= $e($qValue) ?>" placeholder="Ex. Prusa, Découpe...">
    </label>

    <label>
        Catégorie
        <select name="category">
            <option value="">Toutes</option>
            <?php foreach ($categories as $cat): ?>
                <?php
                $catId = (string) ($cat['id_categorie'] ?? $cat['id'] ?? '');
                $catLabel = (string) ($cat['libelle'] ?? $cat['name'] ?? '');
                ?>
                <option value="<?= $e($catId) ?>" <?= $categoryValue === $catId ? 'selected' : '' ?>>
                    <?= $e($catLabel) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <label>
        Statut technique
        <select name="status">
            <option value="">Tous</option>
            <option value="EN_SERVICE" <?= $statusValue === 'EN_SERVICE' ? 'selected' : '' ?>>En service</option>
            <option value="HORS_SERVICE" <?= $statusValue === 'HORS_SERVICE' ? 'selected' : '' ?>>Hors service</option>
        </select>
    </label>

    <div class="actions">
        <button type="submit">Filtrer</button>
        <a class="btn btn-ghost" href="/equipements">Réinitialiser</a>
    </div>
</form>

<?php if (empty($equipment)): ?>
    <p class="vide">Aucun équipement ne correspond aux critères sélectionnés.</p>
<?php else: ?>
    <div class="grid">
        <?php foreach ($equipment as $item): ?>
            <?php
            $id = (int) ($item['id'] ?? 0);
            $equipmentStatus = (string) ($item['status'] ?? '');
            $isHs = strtoupper($equipmentStatus) === 'HORS_SERVICE';
            $statusLabel = match (strtoupper($equipmentStatus)) {
                'EN_SERVICE' => 'En service',
                'HORS_SERVICE' => 'Hors service',
                default => $equipmentStatus,
            };
            $panneBloquante = (int) ($item['a_panne_bloquante'] ?? 0) === 1;
            $incidentsActifs = (int) ($item['incidents_actifs'] ?? 0);
            ?>
            <article class="card equip-card">
                <h3><a href="/equipements/<?= $id ?>"><?= $e($item['name'] ?? '') ?></a></h3>
                <p class="meta">
                    <?= $e($item['category'] ?? '') ?>
                    <?php if (($item['localisation'] ?? '') !== ''): ?>
                        · <?= $e($item['localisation']) ?>
                    <?php endif; ?>
                </p>
                <p>
                    <span class="badge <?= $isHs ? 'badge-hs' : 'badge-ok' ?>"><?= $e($statusLabel) ?></span>
                    <?php if ($panneBloquante): ?>
                        <span class="badge-panne" title="Un incident bloquant est ouvert ou en cours sur cet équipement">Panne bloquante</span>
                    <?php endif; ?>
                    <?php if ($incidentsActifs > 0): ?>
                        <span class="incidents-actifs"><?= $e($incidentsActifs) ?> incident<?= $incidentsActifs > 1 ? 's' : '' ?> actif<?= $incidentsActifs > 1 ? 's' : '' ?></span>
                    <?php endif; ?>
                </p>
                <div class="actions">
                    <a class="btn btn-small" href="/equipements/<?= $id ?>">Voir la fiche</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/layout/footer.php'; ?>
