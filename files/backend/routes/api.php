<?php

declare(strict_types=1);

use App\Controller\EquipmentController;
use App\Controller\ReservationController;
use App\Controller\IncidentController;
use App\Http\JsonResponder;
use App\Http\Session;
use App\Middleware\ApiWriteGuard;
use App\Middleware\RequireRole;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

return static function (
    App $app,
    EquipmentController $equipment,
    ReservationController $reservations,
    IncidentController $incidents,
    Session $session
): void {
    $app->group('/api', function (RouteCollectorProxy $group) use ($equipment, $reservations, $incidents, $session): void {
        $group->get('/health', function (Request $request, Response $response): Response {
            return JsonResponder::respond($response, ['status' => 'ok']);
        });

        $group->get('/equipment', [$equipment, 'apiIndex']);
        $group->get('/equipment/{id:[0-9]+}', [$equipment, 'apiShow']);

        // Réservations de l'utilisateur connecté.
        $group->get('/reservations', [$reservations, 'mesCreneaux'])
            ->add(new RequireRole($session, ['ADHERENT', 'TECHNICIEN', 'ADMIN'], true));

        // Détails d'une réservation (si l'utilisateur est l'auteur ou un technicien).
        $group->get('/incidents/{id:[0-9]+}', [$incidents, 'show'])
            ->add(new RequireRole($session, ['ADHERENT', 'TECHNICIEN', 'ADMIN'], true));

        // Toute personne connectée peut réserver ; les règles métier sont dans le service.
        $group->post('/reservations', [$reservations, 'create'])
            ->add(new RequireRole($session, ['ADHERENT', 'TECHNICIEN', 'ADMIN'], true));
        $group->post('/reservations/{id:[0-9]+}/annuler', [$reservations, 'cancel'])
            ->add(new RequireRole($session, ['ADHERENT', 'TECHNICIEN', 'ADMIN'], true));

        // Confirmation d'une demande (R1) : réservée aux techniciens et administrateurs.
        $group->post('/reservations/{id:[0-9]+}/confirmer', [$reservations, 'confirm'])
            ->add(new RequireRole($session, ['TECHNICIEN', 'ADMIN'], true));

        // R3 : traitement d'une réservation « à vérifier » (decision : MAINTENIR ou ANNULER).
        $group->post('/reservations/{id:[0-9]+}/verification', [$reservations, 'treatVerification'])
            ->add(new RequireRole($session, ['TECHNICIEN', 'ADMIN'], true));

        // Toute personne connectée peut signaler un incident ; les règles métier sont dans le service.
        $group->post('/incidents', [$incidents, 'create'])
            ->add(new RequireRole($session, ['ADHERENT', 'TECHNICIEN', 'ADMIN'], true));
        
        // Seul un technicien ou un administrateur peut faire avancer un incident (R6).
        $group->post('/incidents/{id:[0-9]+}/transition', [$incidents, 'transition'])
            ->add(new RequireRole($session, ['TECHNICIEN', 'ADMIN'], true));

        // Seul un technicien ou un administrateur peut marquer un incident comme bloquant (R3).
        $group->post('/incidents/{id:[0-9]+}/bloquant', [$incidents, 'toggleBlocking'])
            ->add(new RequireRole($session, ['TECHNICIEN', 'ADMIN'], true));

        // Interventions (socle) : ouverture, dossier, fin. Réservées au personnel.
        $group->post('/incidents/{id:[0-9]+}/interventions', [$incidents, 'openIntervention'])
            ->add(new RequireRole($session, ['TECHNICIEN', 'ADMIN'], true));
        $group->post('/incidents/{id:[0-9]+}/interventions/{iid:[0-9]+}', [$incidents, 'updateIntervention'])
            ->add(new RequireRole($session, ['TECHNICIEN', 'ADMIN'], true));
        $group->post('/incidents/{id:[0-9]+}/interventions/{iid:[0-9]+}/terminer', [$incidents, 'finishIntervention'])
            ->add(new RequireRole($session, ['TECHNICIEN', 'ADMIN'], true));
        
    })->add(new ApiWriteGuard());
};
