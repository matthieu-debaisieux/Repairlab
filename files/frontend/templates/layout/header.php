<?php
/**
 * En-tête commun à toutes les pages : <head>, feuille de style, barre de navigation.
 *
 * Variables attendues (avant le require) :
 * @var string $pageTitle   titre de l'onglet
 * @var string $activeNav   entrée de menu active : 'catalogue', 'espace', 'technicien', 'login' ou ''
 * Fournies par ViewRenderer :
 * @var ?array $currentUser utilisateur connecté (id, name, role) ou null
 * @var string $layoutCsrf  jeton CSRF pour le bouton de déconnexion
 */
$pageTitle = $pageTitle ?? 'RepairLab';
$activeNav = $activeNav ?? '';
$currentUser = $currentUser ?? null;
$layoutCsrf = $layoutCsrf ?? '';
$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$navRole = (string) ($currentUser['role'] ?? '');
$navStaff = in_array($navRole, ['TECHNICIEN', 'ADMIN'], true);
$navLink = static function (string $key, string $href, string $label) use ($activeNav, $h): string {
    $current = $key === $activeNav ? ' aria-current="page"' : '';

    return '<a href="' . $h($href) . '"' . $current . '>' . $h($label) . '</a>';
};
$roleLabels = ['ADHERENT' => 'Adhérent', 'TECHNICIEN' => 'Technicien', 'ADMIN' => 'Administrateur'];
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $h($pageTitle) ?> — RepairLab</title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="/equipements">RepairLab <small>La Fabrique Commune</small></a>
        <nav class="mainnav" aria-label="Menu principal">
            <?= $navLink('catalogue', '/equipements', 'Catalogue') ?>
            <?php if ($currentUser !== null): ?>
                <?= $navLink('espace', '/mon-espace', 'Mon espace') ?>
            <?php endif; ?>
            <?php if ($navStaff): ?>
                <?= $navLink('technicien', '/technicien', 'Technicien') ?>
            <?php endif; ?>
        </nav>
        <div class="usernav">
            <?php if ($currentUser !== null): ?>
                <span class="who"><?= $h($currentUser['name'] ?? '') ?> <span class="badge badge-neutre"><?= $h($roleLabels[$navRole] ?? $navRole) ?></span></span>
                <form class="inline" method="post" action="/logout">
                    <input type="hidden" name="csrf" value="<?= $h($layoutCsrf) ?>">
                    <button type="submit" class="btn btn-small btn-ghost">Se déconnecter</button>
                </form>
            <?php else: ?>
                <a class="btn btn-small" href="/login">Se connecter</a>
            <?php endif; ?>
        </div>
    </div>
</header>
<main class="container">
