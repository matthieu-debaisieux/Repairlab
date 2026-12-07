<?php

declare(strict_types=1);

use App\Controller\AuthController;
use App\Controller\EquipmentController;
use App\Controller\ReservationController;
use App\Database\DatabaseFactory;
use App\Http\Session;
use App\Http\ViewRenderer;
use App\Repository\CreneauPrioritaireRepository;
use App\Repository\EquipmentRepository;
use App\Repository\ReservationRepository;
use App\Repository\UserRepository;
use App\Service\AuthService;
use App\Service\EquipmentService;
use App\Service\ReservationService;
use App\Service\TechnicienDashboardService;
use Dotenv\Dotenv;
use Slim\Factory\AppFactory;
use App\Controller\IncidentController;
use App\Repository\IncidentRepository;
use App\Service\IncidentService;
use App\Repository\InterventionRepository;
use App\Service\InterventionService;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);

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

$reservationController = new    ReservationController( $reservationService, $session, $renderer, $incidentRepository);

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

$app->run();
