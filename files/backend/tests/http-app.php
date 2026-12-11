<?php

declare(strict_types=1);

/**
 * Outils pour tester l'application au niveau HTTP, sans serveur : on construit la vraie
 * application Slim (config/app.php : middlewares CSRF, rôles, routes, contrôleurs) et on lui
 * passe des requêtes avec $app->handle().
 *
 * À inclure AVANT tout affichage : en ligne de commande, la session PHP ne peut plus démarrer
 * après le premier echo. La session est simulée (pas de cookie) : on y place l'utilisateur
 * connecté et le jeton CSRF comme le ferait la page de connexion.
 */

use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

// Sortie mise en tampon (affichée en fin de script) : en ligne de commande, le premier echo
// marquerait les en-têtes comme envoyés, et la connexion / déconnexion ne pourraient plus
// régénérer l'identifiant de session ni poser le cookie.
ob_start();
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/** @var App $app */
$app = require dirname(__DIR__) . '/config/app.php';

const HTTP_TEST_BASE = 'http://127.0.0.1:8080';

/** Simule un utilisateur connecté (comme Session::login) et renvoie son jeton CSRF. */
function connecterComme(int $id, string $role, string $nom = 'Test'): string
{
    $_SESSION['user'] = ['id' => $id, 'name' => $nom, 'role' => $role];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));

    return $_SESSION['csrf'];
}

function deconnecter(): void
{
    $_SESSION = [];
}

/** Envoie un formulaire HTML (application/x-www-form-urlencoded). */
function httpForm(App $app, string $path, array $champs): ResponseInterface
{
    $request = (new ServerRequestFactory())
        ->createServerRequest('POST', HTTP_TEST_BASE . $path)
        ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
        ->withBody((new StreamFactory())->createStream(http_build_query($champs)))
        ->withParsedBody($champs);

    return $app->handle($request);
}

/** Envoie une requête JSON à l'API. */
function httpJson(App $app, string $method, string $path, ?array $donnees = null): ResponseInterface
{
    $request = (new ServerRequestFactory())->createServerRequest($method, HTTP_TEST_BASE . $path);
    if ($donnees !== null) {
        $request = $request
            ->withHeader('Content-Type', 'application/json')
            ->withBody((new StreamFactory())->createStream(json_encode($donnees, JSON_THROW_ON_ERROR)));
    }

    return $app->handle($request);
}

/** Corps JSON décodé d'une réponse (tableau vide si ce n'est pas du JSON). */
function corpsJson(ResponseInterface $response): array
{
    $data = json_decode((string) $response->getBody(), true);

    return is_array($data) ? $data : [];
}
