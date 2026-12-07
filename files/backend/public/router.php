<?php

declare(strict_types=1);

/**
 * Routeur du serveur PHP intégré (composer serve).
 *  - /assets/... : fichiers statiques du front, servis depuis files/frontend/assets ;
 *  - un fichier qui existe dans public/ est servi tel quel ;
 *  - tout le reste passe par l'application Slim (index.php).
 */
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if (str_starts_with($path, '/assets/')) {
    $assetsDir = realpath(dirname(__DIR__, 2) . '/frontend/assets');
    $file = $assetsDir === false ? false : realpath($assetsDir . substr($path, strlen('/assets')));

    // realpath + préfixe : interdit de sortir du dossier assets (ex. /assets/../../backend/.env).
    if ($file !== false && is_file($file) && str_starts_with($file, $assetsDir . DIRECTORY_SEPARATOR)) {
        $types = ['css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml',
            'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'ico' => 'image/x-icon'];
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream') . (in_array($ext, ['css', 'js'], true) ? '; charset=utf-8' : ''));
        header('Content-Length: ' . filesize($file));
        readfile($file);

        return true;
    }

    http_response_code(404);
    echo 'Fichier introuvable.';

    return true;
}

$file = __DIR__ . $path;

if ($path !== '/' && is_file($file)) {
    return false;
}

require __DIR__ . '/index.php';
