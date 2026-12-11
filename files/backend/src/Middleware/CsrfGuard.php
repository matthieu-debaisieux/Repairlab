<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Http\Session;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

/**
 * Contrôle CSRF unique pour tous les formulaires HTML (réservations, incidents, interventions,
 * connexion, déconnexion) : chaque POST hors /api/ doit porter le champ caché « csrf »
 * égal au jeton de la session. Sinon : 403 et page d'erreur, sans appeler le contrôleur
 * (donc sans aucune écriture en base).
 * Les routes /api/... ne sont pas concernées : ApiWriteGuard les protège (JSON obligatoire, Origin).
 */
final class CsrfGuard implements MiddlewareInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private Session $session)
    {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        $method = strtoupper($request->getMethod());
        $path = $request->getUri()->getPath();

        if (in_array($method, self::SAFE_METHODS, true) || str_starts_with($path, '/api/')) {
            return $handler->handle($request);
        }

        $body = $request->getParsedBody();
        $token = is_array($body) ? ($body['csrf'] ?? null) : null;

        if (!$this->session->checkCsrf($token)) {
            return $this->deny();
        }

        return $handler->handle($request);
    }

    private function deny(): ResponseInterface
    {
        $response = new Response();
        $response->getBody()->write(
            '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">'
            . '<title>Requête refusée — RepairLab</title>'
            . '<link rel="stylesheet" href="/assets/css/app.css"></head><body><main class="container">'
            . '<h1>Requête refusée</h1>'
            . '<p>Requête refusée : jeton de sécurité absent ou expiré. Rechargez la page.</p>'
            . '<p><a href="/">Retour au catalogue</a></p>'
            . '</main></body></html>'
        );

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store')
            ->withStatus(403);
    }
}
