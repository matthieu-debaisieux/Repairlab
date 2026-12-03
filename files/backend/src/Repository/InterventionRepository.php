<?php

declare(strict_types=1);

namespace App\Repository;

use Medoo\Medoo;
use Throwable;

/**
 * Interventions d'un incident (socle) et techniciens qui y participent (association PARTICIPER).
 * Les écritures qui touchent deux tables sont faites dans une transaction.
 */
final class InterventionRepository
{
    public function __construct(private Medoo $database)
    {
    }

    /**
     * Ouvre une intervention EN_COURS sur l'incident et inscrit le technicien comme participant.
     * La ligne de l'incident est verrouillée (FOR UPDATE) : un changement d'état concurrent attend
     * la fin de la transaction. Retourne null si l'incident n'existe pas ou n'est plus OUVERT / EN_COURS.
     * date_debut prend sa valeur par défaut (CURRENT_TIMESTAMP, heure MySQL).
     */
    public function create(int $idIncident, int $idTechnicien, ?string $diagnostic): ?int
    {
        return $this->transaction(function () use ($idIncident, $idTechnicien, $diagnostic): ?int {
            $verrou = $this->database->pdo->prepare(
                'SELECT statut FROM INCIDENT WHERE id_incident = :id FOR UPDATE'
            );
            $verrou->execute([':id' => $idIncident]);
            if (!in_array($verrou->fetchColumn(), ['OUVERT', 'EN_COURS'], true)) {
                return null;
            }

            $this->database->insert('INTERVENTION', [
                'etat' => 'EN_COURS',
                'diagnostic' => $diagnostic,
                'id_incident' => $idIncident,
            ]);
            $id = (int) $this->database->id();
            $this->ajouterParticipant($id, $idTechnicien);

            return $id;
        });
    }

    public function find(int $id): ?array
    {
        $row = $this->database->get(
            'INTERVENTION',
            ['id_intervention (id)', 'etat (status)', 'diagnostic', 'action', 'resultat_test (test_result)',
                'date_debut (started_at)', 'date_fin (ended_at)', 'id_incident (incident_id)'],
            ['id_intervention' => $id]
        );

        if (!is_array($row)) {
            return null;
        }
        $row['technicians'] = $this->techniciens($id);

        return $row;
    }

    /** Interventions d'un incident, de la plus ancienne à la plus récente, avec leurs techniciens. */
    public function listForIncident(int $idIncident): array
    {
        $rows = $this->database->select(
            'INTERVENTION',
            ['id_intervention (id)', 'etat (status)', 'diagnostic', 'action', 'resultat_test (test_result)',
                'date_debut (started_at)', 'date_fin (ended_at)', 'id_incident (incident_id)'],
            ['id_incident' => $idIncident, 'ORDER' => ['id_intervention' => 'ASC']]
        );
        if (!is_array($rows)) {
            return [];
        }

        foreach ($rows as &$row) {
            $row['technicians'] = $this->techniciens((int) $row['id']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Met à jour le dossier, seulement si l'intervention est toujours EN_COURS (UPDATE conditionnel),
     * et inscrit le technicien comme participant. Retourne false si elle a été terminée entre-temps.
     *
     * @param array<string, ?string> $champs colonnes à modifier (diagnostic, action, resultat_test) ;
     *        une colonne absente du tableau n'est pas touchée, pour ne pas écraser une saisie concurrente.
     */
    public function updateDossier(int $id, int $idTechnicien, array $champs): bool
    {
        $champs = array_intersect_key($champs, array_flip(['diagnostic', 'action', 'resultat_test']));

        return $this->transaction(function () use ($id, $idTechnicien, $champs): bool {
            if ($champs !== []) {
                $this->database->update('INTERVENTION', $champs, ['id_intervention' => $id, 'etat' => 'EN_COURS']);
            }
            // rowCount() vaut 0 aussi quand les valeurs n'ont pas changé : on relit donc l'état,
            // dans la même transaction, pour savoir si l'intervention était bien EN_COURS.
            if (!$this->database->has('INTERVENTION', ['id_intervention' => $id, 'etat' => 'EN_COURS'])) {
                return false;
            }
            $this->ajouterParticipant($id, $idTechnicien);

            return true;
        });
    }

    /**
     * Termine l'intervention : seulement si elle est EN_COURS et que son diagnostic est renseigné
     * (conditions dans l'UPDATE). Retourne false sinon.
     */
    public function terminer(int $id, int $idTechnicien): bool
    {
        return $this->transaction(function () use ($id, $idTechnicien): bool {
            $statement = $this->database->pdo->prepare(
                "UPDATE INTERVENTION
                SET etat = 'TERMINEE', date_fin = NOW()
                WHERE id_intervention = :id
                    AND etat = 'EN_COURS'
                    AND diagnostic IS NOT NULL
                    AND TRIM(diagnostic) <> ''"
            );
            $statement->execute([':id' => $id]);
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $this->ajouterParticipant($id, $idTechnicien);

            return true;
        });
    }

    /** @return array<int, array{id: int, name: string}> */
    private function techniciens(int $idIntervention): array
    {
        $rows = $this->database->select(
            'PARTICIPER (P)',
            ['[>]UTILISATEUR (U)' => ['id_utilisateur' => 'id_utilisateur']],
            ['U.id_utilisateur (id)', 'U.nom (name)'],
            ['P.id_intervention' => $idIntervention, 'ORDER' => ['U.nom' => 'ASC']]
        );

        return is_array($rows) ? $rows : [];
    }

    private function ajouterParticipant(int $idIntervention, int $idTechnicien): void
    {
        $statement = $this->database->pdo->prepare(
            // ON DUPLICATE KEY plutôt que INSERT IGNORE : un doublon est ignoré, mais une clé étrangère invalide reste une erreur.
            'INSERT INTO PARTICIPER (id_utilisateur, id_intervention) VALUES (:u, :i)
            ON DUPLICATE KEY UPDATE id_utilisateur = id_utilisateur'
        );
        $statement->execute([':u' => $idTechnicien, ':i' => $idIntervention]);
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        $pdo = $this->database->pdo;
        $pdo->beginTransaction();

        try {
            $result = $work();
            $pdo->commit();

            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
