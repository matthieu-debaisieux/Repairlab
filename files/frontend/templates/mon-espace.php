<?php
/** @var array<string, mixed> $user */
/** @var array<int, array<string, mixed>> $reservations */
/** @var array<int, array<string, mixed>> $incidents */
/** @var string $csrf */
/** @var ?string $flashError */
/** @var ?string $flashSuccess */

$flashError = $flashError ?? null;
$flashSuccess = $flashSuccess ?? null;
$reservations = $reservations ?? [];
$incidents = $incidents ?? [];
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$badgeReservation = static fn (string $s): string => match ($s) {
    'CONFIRMEE' => 'badge-ok',
    'DEMANDEE' => 'badge-info',
    default => 'badge-neutre',
};
$badgeIncident = static fn (string $s): string => match ($s) {
    'OUVERT' => 'badge-hs',
    'EN_COURS' => 'badge-attention',
    'RESOLU' => 'badge-ok',
    default => 'badge-neutre',
};
$pageTitle = 'Mon espace';
$activeNav = 'espace';
require __DIR__ . '/layout/header.php';
?>

<div class="page-head">
    <h1>Mon espace</h1>
</div>
<?php if (!empty($flashError)): ?>
    <p class="error" role="alert"><?= $e($flashError) ?></p>
<?php endif; ?>
<?php if (!empty($flashSuccess)): ?>
    <p class="success" role="status"><?= $e($flashSuccess) ?></p>
<?php endif; ?>

<div class="section-head">
    <h2>Mes réservations</h2>
    <div class="mini-filter">
        <select id="res-statut" aria-label="Filtrer les réservations">
            <option value="ACTIVES" selected>Actives</option>
            <option value="TOUTES">Toutes</option>
            <option value="CONFIRMEE">CONFIRMEE</option>
            <option value="DEMANDEE">DEMANDEE</option>
            <option value="PASSEE">PASSEE</option>
            <option value="ANNULEE">ANNULEE</option>
            <option value="TERMINEE">TERMINEE</option>
        </select>
        <input id="res-q" type="search" placeholder="Machine..." aria-label="Rechercher une réservation">
    </div>
</div>

<?php if (empty($reservations)): ?>
    <p class="vide">Aucune réservation enregistrée pour le moment. <a href="/equipements">Parcourir les équipements</a>.</p>
<?php else: ?>
    <div class="table-wrap">
    <table id="table-reservations">
        <thead>
            <tr>
                <th>#</th>
                <th>Équipement</th>
                <th>Début</th>
                <th>Fin</th>
                <th>Statut</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($reservations as $res): ?>
            <?php
            $resId = (int) ($res['id'] ?? $res['id_reservation'] ?? 0);
            $equipId = (int) ($res['equipment_id'] ?? $res['id_equipement'] ?? 0);
            $equipName = (string) ($res['equipment'] ?? $res['equipement'] ?? $res['equipement_nom'] ?? ('Équipement #' . $equipId));
            $debut = (string) ($res['debut'] ?? $res['date_debut'] ?? '');
            $fin = (string) ($res['fin'] ?? $res['date_fin'] ?? '');
            $statut = strtoupper((string) ($res['statut'] ?? $res['status'] ?? ''));
            // Aucun traitement ne passe les réservations à TERMINEE : une réservation active dont la fin
            // est dépassée (calcul fait par MySQL) est affichée « PASSEE », sans action possible.
            if ((int) ($res['est_passee'] ?? 0) === 1 && in_array($statut, ['DEMANDEE', 'CONFIRMEE'], true)) {
                $statut = 'PASSEE';
            }
            ?>
            <tr data-statut="<?= $e($statut) ?>">
                <td><?= $resId ?></td>
                <td>
                    <?php if ($equipId > 0): ?>
                        <a href="/equipements/<?= $equipId ?>"><?= $e($equipName) ?></a>
                    <?php else: ?>
                        <?= $e($equipName) ?>
                    <?php endif; ?>
                </td>
                <td><?= $e($debut) ?></td>
                <td><?= $e($fin) ?></td>
                <td>
                    <span class="badge <?= $badgeReservation($statut) ?>"><?= $e($statut) ?></span>
                    <?php if ((int) ($res['a_verifier'] ?? $res['to_check'] ?? 0) === 1 && in_array($statut, ['DEMANDEE', 'CONFIRMEE'], true)): ?>
                        <br><span class="badge a-verifier" title="Une panne bloquante a été déclarée sur cette machine : un technicien doit vérifier cette réservation.">À vérifier (panne)</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($resId > 0 && in_array($statut, ['DEMANDEE', 'CONFIRMEE'], true)): ?>
                        <form class="inline" method="post" action="/reservations/<?= $resId ?>/annuler">
                            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                            <button type="submit" class="btn btn-small btn-danger">Annuler</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>

<div class="section-head">
    <h2>Mes incidents</h2>
    <div class="mini-filter">
        <select id="inc-statut" aria-label="Filtrer les incidents">
            <option value="ACTIFS" selected>Non clôturés</option>
            <option value="TOUS">Tous</option>
            <option value="OUVERT">OUVERT</option>
            <option value="EN_COURS">EN_COURS</option>
            <option value="RESOLU">RESOLU</option>
            <option value="CLOTURE">CLOTURE</option>
        </select>
        <input id="inc-q" type="search" placeholder="Titre, machine..." aria-label="Rechercher un incident">
    </div>
</div>

<?php if (empty($incidents)): ?>
    <p class="vide">Vous n'avez signalé aucun incident. Pour signaler un problème, ouvrez la fiche de la machine depuis le <a href="/equipements">catalogue</a>.</p>
<?php else: ?>
    <div class="table-wrap">
    <table id="table-incidents">
        <thead>
            <tr>
                <th>#</th>
                <th>Titre</th>
                <th>Équipement</th>
                <th>État</th>
                <th>Lien</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($incidents as $inc): ?>
            <?php
            $incId = (int) ($inc['id'] ?? $inc['id_incident'] ?? 0);
            $incTitle = (string) ($inc['title'] ?? $inc['titre'] ?? ('Incident #' . $incId));
            $incEquip = (string) ($inc['equipment'] ?? $inc['equipement'] ?? '');
            $incStatus = strtoupper((string) ($inc['status'] ?? $inc['statut'] ?? ''));
            ?>
            <tr data-statut="<?= $e($incStatus) ?>">
                <td><?= $incId ?></td>
                <td><?= $e($incTitle) ?></td>
                <td><?= $e($incEquip) ?></td>
                <td><span class="badge <?= $badgeIncident($incStatus) ?>"><?= $e($incStatus) ?></span></td>
                <td>
                    <?php if ($incId > 0): ?>
                        <a class="btn btn-small btn-secondary" href="/incidents/<?= $incId ?>">Voir l'incident</a>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>

<script>
(() => {
    function bindFilter(selectId, inputId, tableId, hiddenStates) {
        const sel = document.getElementById(selectId);
        const inp = document.getElementById(inputId);
        const tbl = document.getElementById(tableId);
        if (!tbl) return;
        const rows = Array.from(tbl.querySelectorAll('tbody tr'));
        // Quand le filtre ne laisse aucune ligne, on cache le tableau et on l'indique par un message.
        const wrap = tbl.closest('.table-wrap') || tbl;
        const empty = document.createElement('p');
        empty.className = 'vide';
        empty.textContent = 'Aucun résultat pour ce filtre. Choisissez « Toutes » / « Tous » pour voir l\'historique.';
        wrap.after(empty);

        const run = () => {
            const mode = sel ? sel.value : 'TOUS';
            const q = inp ? inp.value.trim().toLowerCase() : '';
            rows.forEach((tr) => {
                const st = (tr.dataset.statut || '').toUpperCase();
                const txt = tr.textContent.toLowerCase();
                const okStatut =
                    (mode === 'ACTIVES' || mode === 'ACTIFS') ? !hiddenStates.includes(st) :
                    (mode === 'TOUS' || mode === 'TOUTES') ? true :
                    st === mode;
                const okText = q === '' || txt.includes(q);
                tr.style.display = (okStatut && okText) ? '' : 'none';
            });
            const visible = rows.some((tr) => tr.style.display !== 'none');
            wrap.style.display = visible ? '' : 'none';
            empty.style.display = visible ? 'none' : '';
        };

        if (sel) sel.addEventListener('change', run);
        if (inp) inp.addEventListener('input', run);
        run();
    }

    bindFilter('res-statut', 'res-q', 'table-reservations', ['ANNULEE', 'TERMINEE', 'PASSEE']);
    bindFilter('inc-statut', 'inc-q', 'table-incidents', ['CLOTURE']);
})();
</script>
<?php require __DIR__ . '/layout/footer.php'; ?>
