<?php

declare(strict_types=1);

/**
 * Construit l'application Slim (services, middlewares, routes) sans la lancer.
 * - public/index.php l'exécute avec $app->run() ;
 * - les tests HTTP (tests/http-app.php) lui envoient des requêtes avec $app->handle().
 */

use App\Controller\AuthController;
use App\Controller\EquipmentController;
use App\Controller\IncidentController;
use App\Controller\ReservationController;
use App\Database\DatabaseFactory;
use App\Http\Session;
use App\Http\ViewRenderer;
use App\Middleware\CsrfGuard;
use App\Repository\CreneauPrioritaireRepository;
use App\Repository\EquipmentRepository;
use App\Repository\IncidentRepository;
use App\Repository\InterventionRepository;
use App\Repository\ReservationRepository;
use App\Repository\UserRepository;
use App\Service\AuthService;
use App\Service\EquipmentService;
use App\Service\IncidentService;
use App\Service\InterventionService;
use App\Service\ReservationService;
use App\Service\TechnicienDashboardService;
use Dotenv\Dotenv;
use Slim\App;
use Slim\Factory\AppFactory;

$root = dirname(__DIR__);

require_once $root . '/vendor/autoload.php';

Dotenv::createImmutable($root)->safeLoad();

$settings = require $root . '/config/settings.php';

$app = AppFactory::create();

$database = DatabaseFactory::create($settings['database']);
$session = new Session();
// Le front (gabarits PHP et feuille de style) est dans files/frontend, à côté du backend.
$renderer = new ViewRenderer(dirname($root) . '/frontend/templates', $session);

$reservationService = new ReservationService(
    new ReservationRepository($database),
    new CreneauPrioritaireRepository($database)
);

$equipmentController = new EquipmentController(
    new EquipmentService(new EquipmentRepository($database)),
    $renderer,
    $session,
    $reservationService
);

$authController = new AuthController(
    new AuthService(new UserRepository($database)),
    $session,
    $renderer,
    new TechnicienDashboardService($database),
    $reservationService
);

$incidentRepository = new IncidentRepository($database);
$incidentController = new IncidentController(
    new IncidentService($incidentRepository),
    $session,
    $renderer,
    new InterventionService(new InterventionRepository($database), $incidentRepository)
);

$reservationController = new ReservationController($reservationService, $session, $renderer, $incidentRepository);

// Ordre d'exécution (Slim exécute en premier le dernier middleware ajouté) :
// erreurs -> routage -> lecture du corps -> CSRF des formulaires -> rôle de la route -> contrôleur.
$app->add(new CsrfGuard($session));
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();
$app->addErrorMiddleware(
    $settings['app']['debug'],
    true,
    true
);

(require $root . '/routes/web.php')($app, $equipmentController, $reservationController, $incidentController, $session);

(require $root . '/routes/api.php')($app, $equipmentController, $reservationController, $incidentController, $session);

(require $root . '/routes/auth.php')($app, $authController, $session, $reservationController);

return $app;
