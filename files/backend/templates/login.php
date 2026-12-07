<?php
/** @var ?string $error */
/** @var string $email */
/** @var string $csrf */
?>
<?php
$pageTitle = 'Connexion';
$activeNav = 'login';
require __DIR__ . '/layout/header.php';
?>

<div class="narrow">
    <div class="card">
        <h1>Connexion</h1>

        <?php if ($error !== null): ?>
            <p class="error" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <form class="stack" method="post" action="/login">
            <input type="hidden" name="csrf"
                   value="<?= htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            <label>
                Adresse e-mail
                <input type="email" name="email" required maxlength="190" autocomplete="username"
                       value="<?= htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            </label>

            <label>
                Mot de passe
                <input type="password" name="password" required maxlength="200" autocomplete="current-password">
            </label>

            <button type="submit">Se connecter</button>
        </form>
    </div>

    <p><a class="back" href="/">&larr; Retour au catalogue</a></p>
</div>

<?php require __DIR__ . '/layout/footer.php'; ?>
