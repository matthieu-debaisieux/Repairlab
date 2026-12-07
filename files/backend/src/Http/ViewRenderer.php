<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Rend un gabarit PHP du front (files/frontend/templates/).
 * Si une Session est fournie, chaque gabarit reçoit aussi $currentUser (utilisateur connecté ou null)
 * et $layoutCsrf (jeton CSRF), utilisés par l'en-tête commun (files/frontend/templates/layout/header.php)
 * pour afficher le menu selon le rôle et le bouton de déconnexion.
 */
final class ViewRenderer
{
    public function __construct(private string $basePath, private ?Session $session = null)
    {
    }

    public function render(
        ResponseInterface $response,
        string $template,
        array $data = [],
        int $status = 200
    ): ResponseInterface {
        $file = $this->basePath . '/' . $template . '.php';

        if (!is_file($file)) {
            throw new RuntimeException('Vue introuvable : ' . $template);
        }

        if ($this->session !== null) {
            $data += [
                'currentUser' => $this->session->user(),
                'layoutCsrf' => $this->session->csrfToken(),
            ];
        }
        $data += ['currentUser' => null, 'layoutCsrf' => ''];

        extract($data, EXTR_SKIP);

        ob_start();
        require $file;
        $html = (string) ob_get_clean();

        $response->getBody()->write($html);

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withStatus($status);
    }
}
