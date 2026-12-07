<?php
/** @var string $title */
/** @var array $user */
/** @var string $csrf */
/** @var ?array $dashboard */
$dashboard = $dashboard ?? null;
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$isStaff = in_array($user['role'], ['TECHNICIEN', 'ADMIN'], true);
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
$pageTitle = (string) $title;
$activeNav = isset($dashboard) && $dashboard !== null ? 'technicien' : 'espace';
require __DIR__ . '/layout/header.php';
?>

<div class="page-head">
    <h1><?= $e($title) ?></h1>
</div>

<?php if (!empty($flashError)): ?>
    <p class="error" role="alert"><?= $e($flashError) ?></p>
<?php endif; ?>

<?php if (!empty($flashSuccess)): ?>
    <p class="success" role="status"><?= $e($flashSuccess) ?></p>
<?php endif; ?>

<?php if ($dashboard !== null): ?>
    <div class="kpis">
        <div class="kpi"><strong><?= (int) $dashboard['kpis']['pending_reservations_count'] ?></strong>Demandes en attente</div>
        <div class="kpi"><strong><?= (int) $dashboard['kpis']['open_incidents_count'] ?></strong>Incidents non clôturés</div>
        <div class="kpi"><strong><?= (int) $dashboard['kpis']['out_of_service_count'] ?></strong>Machines hors service</div>
        <div class="kpi"><strong><?= (int) ($dashboard['kpis']['to_check_reservations_count'] ?? 0) ?></strong>Réservations à vérifier</div>
    </div>

    <?php $myReservations = $myReservations ?? []; ?>
    <h2>Mes réservations</h2>
    <?php if ($myReservations === []): ?>
        <p class="vide">Vous n'avez aucune réservation enregistrée.</p>
    <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Machine</th>
                    <th>Début</th>
                    <th>Fin</th>
                    <th>Statut</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($myReservations as $resa): ?>
                <?php
                $idResa = (int) ($resa['id_reservation'] ?? 0);
                $statut = (string) ($resa['statut'] ?? '');
                // Réservation active dont la fin est dépassée (calcul MySQL) : affichée PASSEE, plus annulable.
                if ((int) ($resa['est_passee'] ?? 0) === 1 && in_array($statut, ['DEMANDEE', 'CONFIRMEE'], true)) {
                    $statut = 'PASSEE';
                }
                $peutAnnuler = in_array($statut, ['DEMANDEE', 'CONFIRMEE'], true);
                ?>
                <tr>
                    <td><?= $e($resa['equipement_nom'] ?? '') ?></td>
                    <td><?= $e($resa['date_debut'] ?? '') ?></td>
                    <td><?= $e($resa['date_fin'] ?? '') ?></td>
                    <td><span class="badge <?= $badgeReservation($statut) ?>"><?= $e($statut) ?></span></td>
                    <td>
                        <?php if ($peutAnnuler): ?>
                            <form class="inline" method="post" action="/reservations/<?= $idResa ?>/annuler">
                                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                                <button type="submit" class="btn btn-small btn-danger">Annuler</button>
                            </form>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

    <h2>Demandes en attente de validation</h2>
    <?php if ($dashboard['pending_reservations'] === []): ?>
        <p class="vide">Aucune demande en attente.</p>
    <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead><tr>
                <th>Machine</th>
                <th>Adhérent</th>
                <th>Début</th>
                <th>Fin</th>
                <?php if ($isStaff): ?><th>Action</th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($dashboard['pending_reservations'] as $r): ?>
                <?php $idResa = (int) ($r['id_reservation'] ?? 0); ?>
                <tr>
                    <td><?= $e($r['equipement_nom']) ?></td>
                    <td><?= $e($r['utilisateur_nom']) ?></td>
                    <td><?= $e($r['date_debut']) ?></td>
                    <td><?= $e($r['date_fin']) ?></td>
                    <?php if ($isStaff): ?>
                        <td>
                            <form class="inline" method="post" action="/technicien/reservations/<?= $idResa ?>/confirmer">
                                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                                <button type="submit" class="btn btn-small">Confirmer</button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

    <h2 id="a-verifier">Réservations à vérifier (panne bloquante, R3)</h2>
    <?php $toCheck = $dashboard['to_check_reservations'] ?? []; ?>
    <?php if ($toCheck === []): ?>
        <p class="vide">Aucune réservation à vérifier.</p>
    <?php else: ?>
        <p class="hint">Ces réservations ont été posées sur une machine déclarée en panne bloquante. Maintenez-les une fois la machine réparée, ou annulez-les.</p>
        <div class="table-wrap">
        <table>
            <thead><tr>
                <th>Machine</th>
                <th>Adhérent</th>
                <th>Début</th>
                <th>Fin</th>
                <th>Statut</th>
                <th>Panne</th>
                <?php if ($isStaff): ?><th>Décision</th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($toCheck as $r): ?>
                <?php
                $idResa = (int) ($r['id_reservation'] ?? 0);
                $panneActive = ($r['panne_active'] ?? false) === true;
                ?>
                <tr>
                    <td><?= $e($r['equipement_nom'] ?? '') ?></td>
                    <td><?= $e($r['utilisateur_nom'] ?? '') ?></td>
                    <td><?= $e($r['date_debut'] ?? '') ?></td>
                    <td><?= $e($r['date_fin'] ?? '') ?></td>
                    <td><span class="badge <?= $badgeReservation((string) ($r['statut'] ?? '')) ?>"><?= $e($r['statut'] ?? '') ?></span></td>
                    <td><?= $panneActive ? '<span class="badge badge-hs">Toujours en panne</span>' : '<span class="badge badge-ok">Plus de panne bloquante</span>' ?></td>
                    <?php if ($isStaff): ?>
                        <td>
                            <?php if (!$panneActive): ?>
                                <form class="inline" method="post" action="/technicien/reservations/<?= $idResa ?>/verification">
                                    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                                    <input type="hidden" name="decision" value="MAINTENIR">
                                    <button type="submit" class="btn btn-small">Maintenir</button>
                                </form>
                            <?php endif; ?>
                            <form class="inline" method="post" action="/technicien/reservations/<?= $idResa ?>/verification">
                                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                                <input type="hidden" name="decision" value="ANNULER">
                                <button type="submit" class="btn btn-small btn-danger">Annuler</button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

    <h2>Incidents non clôturés</h2>
    <?php if ($dashboard['open_incidents'] === []): ?>
        <p class="vide">Aucun incident actif.</p>
    <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead><tr><th>N°</th><th>Titre</th><th>Machine</th><th>État</th><th>Bloquant</th><th>Lien</th></tr></thead>
            <tbody>
            <?php foreach ($dashboard['open_incidents'] as $i): ?>
                <tr>
                    <td><?= (int) $i['id_incident'] ?></td>
                    <td><?= $e($i['titre']) ?></td>
                    <td><?= $e($i['equipement_nom']) ?></td>
                    <td><span class="badge <?= $badgeIncident((string) $i['statut']) ?>"><?= $e($i['statut']) ?></span></td>
                    <td><?= (int) $i['est_bloquant'] === 1 ? '<span class="badge-panne">Oui</span>' : 'Non' ?></td>
                    <td>
                        <a class="btn btn-small btn-secondary" href="/incidents/<?= (int) $i['id_incident'] ?>">Voir l'incident</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

    <h2>Machines hors service</h2>
    <?php if ($dashboard['out_of_service_equipments'] === []): ?>
        <p class="vide">Toutes les machines sont en service.</p>
    <?php else: ?>
        <ul class="card liste-simple">
            <?php foreach ($dashboard['out_of_service_equipments'] as $m): ?>
                <li><span class="badge badge-hs">Hors service</span> <strong><?= $e($m['nom']) ?></strong> <span class="muted">(<?= $e($m['localisation']) ?>)</span></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/layout/footer.php'; ?>

