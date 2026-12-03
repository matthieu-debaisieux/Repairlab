<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\IncidentRefuse;
use App\Repository\IncidentRepository;
use App\Repository\InterventionRepository;

/**
 * Interventions (socle) : un incident est traité par une ou plusieurs interventions.
 *
 * Règles :
 *  - seul le personnel (TECHNICIEN, ADMIN) ouvre, renseigne ou termine une intervention ;
 *  - une intervention ne s'ouvre que sur un incident existant et actif (OUVERT ou EN_COURS) ;
 *  - le dossier (diagnostic, action, résultat de test) se modifie tant que l'intervention est EN_COURS ;
 *  - terminer exige au moins le diagnostic ; une intervention TERMINEE n'est plus modifiable ;
 *  - chaque technicien qui agit est inscrit dans PARTICIPER (le personnel, admin compris) ;
 *  - l'incident ne peut passer RESOLU qu'une fois ses interventions terminées (IncidentService::changerEtat).
 * Le dossier complet (les trois champs) n'est exigé que pour la remise en service de la machine (R10, à venir).
 */
final class InterventionService
{
    private const LONGUEUR_MAX = 5000;
    private const INCIDENT_ACTIF = ['OUVERT', 'EN_COURS'];

    public function __construct(
        private readonly InterventionRepository $interventions,
        private readonly IncidentRepository $incidents
    ) {
    }

    /** Lecture : l'accès à l'incident est vérifié par IncidentService::consulter avant l'appel. */
    public function listerPourIncident(int $idIncident): array
    {
        return $this->interventions->listForIncident($idIncident);
    }

    public function ouvrir(int $idIncident, ?string $diagnostic, int $idUtilisateur, string $role): array
    {
        $this->exigerPersonnel($role);

        $incident = $this->incidents->find($idIncident) ?? throw IncidentRefuse::motif('INCIDENT_INTROUVABLE');
        if (!in_array((string) $incident['status'], self::INCIDENT_ACTIF, true)) {
            throw IncidentRefuse::motif('INCIDENT_CLOS', 'Une intervention ne peut être ouverte que sur un incident OUVERT ou EN_COURS.');
        }

        $id = $this->interventions->create($idIncident, $idUtilisateur, $this->texte($diagnostic, 'Le diagnostic'))
            // L'incident a changé d'état entre la lecture et l'ouverture (verrou dans le dépôt).
            ?? throw IncidentRefuse::motif('ETAT_MODIFIE');

        return $this->interventions->find($id) ?? ['id' => $id];
    }

    /**
     * Un champ null (absent de la requête) garde sa valeur actuelle ; une chaîne vide l'efface.
     */
    public function renseignerDossier(
        int $idIncident,
        int $idIntervention,
        ?string $diagnostic,
        ?string $action,
        ?string $resultatTest,
        int $idUtilisateur,
        string $role
    ): array {
        $this->exigerPersonnel($role);
        $this->exigerEnCours($idIncident, $idIntervention);

        // Seuls les champs envoyés sont écrits : deux techniciens qui renseignent chacun un champ
        // différent en même temps ne s'écrasent pas.
        $champs = [];
        if ($diagnostic !== null) {
            $champs['diagnostic'] = $this->texte($diagnostic, 'Le diagnostic');
        }
        if ($action !== null) {
            $champs['action'] = $this->texte($action, 'L\'action');
        }
        if ($resultatTest !== null) {
            $champs['resultat_test'] = $this->texte($resultatTest, 'Le résultat de test');
        }

        $ok = $this->interventions->updateDossier($idIntervention, $idUtilisateur, $champs);
        if (!$ok) {
            throw IncidentRefuse::motif('INTERVENTION_TERMINEE');
        }

        return $this->interventions->find($idIntervention) ?? ['id' => $idIntervention];
    }

    public function terminer(int $idIncident, int $idIntervention, int $idUtilisateur, string $role): array
    {
        $this->exigerPersonnel($role);
        $intervention = $this->exigerEnCours($idIncident, $idIntervention);

        if (trim((string) ($intervention['diagnostic'] ?? '')) === '') {
            throw IncidentRefuse::motif('DIAGNOSTIC_REQUIS');
        }
        if (!$this->interventions->terminer($idIntervention, $idUtilisateur)) {
            // L'UPDATE conditionnel n'a rien changé : l'intervention a été modifiée entre-temps.
            throw IncidentRefuse::motif('ETAT_MODIFIE', 'L\'intervention a été modifiée entre-temps : rechargez la page.');
        }

        return $this->interventions->find($idIntervention) ?? $intervention;
    }

    private function exigerPersonnel(string $role): void
    {
        if (!in_array($role, ['TECHNICIEN', 'ADMIN'], true)) {
            throw IncidentRefuse::motif('ACCES_REFUSE');
        }
    }

    /** L'intervention doit exister, appartenir à l'incident de l'adresse et être EN_COURS. */
    private function exigerEnCours(int $idIncident, int $idIntervention): array
    {
        $intervention = $this->interventions->find($idIntervention);
        if ($intervention === null || (int) $intervention['incident_id'] !== $idIncident) {
            throw IncidentRefuse::motif('INTERVENTION_INTROUVABLE');
        }
        if ((string) $intervention['status'] !== 'EN_COURS') {
            throw IncidentRefuse::motif('INTERVENTION_TERMINEE');
        }

        return $intervention;
    }

    /** Texte facultatif : espaces retirés, vide => NULL (champ « non renseigné »), longueur bornée. */
    private function texte(?string $valeur, string $libelle): ?string
    {
        // Les navigateurs envoient les retours à la ligne en CRLF mais les comptent pour 1 dans maxlength.
        $valeur = $valeur === null ? '' : trim(str_replace("\r\n", "\n", $valeur));
        if (mb_strlen($valeur) > self::LONGUEUR_MAX) {
            throw IncidentRefuse::motif('VALIDATION_ERROR', "$libelle ne doit pas dépasser " . self::LONGUEUR_MAX . ' caractères.');
        }

        return $valeur === '' ? null : $valeur;
    }
}
