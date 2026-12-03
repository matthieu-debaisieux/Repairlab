<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\ReservationRefusee;
use Medoo\Medoo;
use PDO;
use PDOException;

final class ReservationRepository
{
    public function __construct(private Medoo $database)
    {
    }
    /**
     * Crée la réservation via la procédure stockée (contrôle du chevauchement
     * et insertion dans une seule transaction).
     *
     * @throws ReservationRefusee
     */
    public function create(
        int $userId,
        int $equipmentId,
        string $start,
        string $end,
        string $statutInitial = 'CONFIRMEE',
        ?int $idCreneau = null
    ): array {
        $pdo = $this->database->pdo;

        try {
            $statement = $pdo->prepare(
                'CALL sp_creer_reservation(:u, :e, :d, :f, :s, :c, @new_id)'
            );
            $statement->bindValue(':u', $userId, PDO::PARAM_INT);
            $statement->bindValue(':e', $equipmentId, PDO::PARAM_INT);
            $statement->bindValue(':d', $start, PDO::PARAM_STR);
            $statement->bindValue(':f', $end, PDO::PARAM_STR);
            $statement->bindValue(':s', $statutInitial, PDO::PARAM_STR);
            $statement->bindValue(':c', $idCreneau, $idCreneau === null ? PDO::PARAM_NULL : PDO::PARAM_INT);

            $statement->execute();
            $statement->closeCursor();

            $id = (int) $pdo->query('SELECT @new_id')->fetchColumn();
        } catch (PDOException $e) {
            $refus = ReservationRefusee::fromPdo($e);
            if ($refus === null) {
                throw $e;
            }
            throw $refus;
        }

        return $this->find($id) ?? ['id' => $id];
    }

    public function find(int $id): ?array
    {
        $row = $this->database->get(
            'RESERVATION (R)',
            ['[>]EQUIPEMENT (E)' => ['id_equipement' => 'id_equipement']],
            [
                'R.id_reservation (id)',
                'R.date_debut (start)',
                'R.date_fin (end)',
                'R.statut (status)',
                'R.id_utilisateur (user_id)',
                'E.id_equipement (equipment_id)',
                'E.nom (equipment)',
            ],
            ['R.id_reservation' => $id]
        );

        return is_array($row) ? $row : null;
    }

    /** Créneaux à venir qui bloquent l'équipement, sans aucune donnée personnelle (affichage public). */
    public function takenSlots(int $equipmentId): array
    {
        return $this->database->select(
            'RESERVATION',
            [
                'date_debut (start)',
                'date_fin (end)',
            ],
            [
                'id_equipement' => $equipmentId,
                'statut' => ['DEMANDEE', 'CONFIRMEE'],
                'date_fin[>]' => date('Y-m-d H:i:s'),
                'ORDER' => ['date_debut' => 'ASC'],
            ]
        );
    }

    public function forUser(int $userId): array
    {
        return $this->database->select(
            'RESERVATION (R)',
            ['[>]EQUIPEMENT (E)' => ['id_equipement' => 'id_equipement']],
            [
                'R.id_reservation (id)',
                'R.date_debut (start)',
                'R.date_fin (end)',
                'R.statut (status)',
                'R.a_verifier (to_check)',
                'E.nom (equipment)',
            ],
            [
                'R.id_utilisateur' => $userId,
                'ORDER' => ['R.date_debut' => 'DESC'],
            ]
        );
    }

    public function cancel(int $id): void
    {
        $this->database->update(
            'RESERVATION',
            ['statut' => 'ANNULEE'],
            ['id_reservation' => $id]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $idReservation): ?array
    {
        $row = $this->database->get(
            'RESERVATION (R)',
            [
                '[>]EQUIPEMENT (E)' => ['id_equipement' => 'id_equipement'],
                '[>]UTILISATEUR (U)' => ['id_utilisateur' => 'id_utilisateur'],
                '[>]CRENEAU_PRIORITAIRE (C)' => ['id_creneau' => 'id_creneau'],
            ],
            [
                'R.id_reservation',
                'R.date_debut',
                'R.date_fin',
                'R.statut',
                'R.a_verifier',
                'R.id_utilisateur',
                'R.id_equipement',
                'R.id_creneau',
                // Calculé par MySQL (même horloge que la procédure de réservation, pas celle de PHP).
                'est_passee' => Medoo::raw('<R.date_fin> <= NOW()'),
                'E.nom (equipement_nom)',
                'U.nom (utilisateur_nom)',
                'C.libelle_atelier',
            ],
            ['R.id_reservation' => $idReservation]
        );

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findByUser(int $idUtilisateur): array
    {
        $rows = $this->database->select(
            'RESERVATION (R)',
            [
                '[>]EQUIPEMENT (E)' => ['id_equipement' => 'id_equipement'],
                '[>]CRENEAU_PRIORITAIRE (C)' => ['id_creneau' => 'id_creneau'],
            ],
            [
                'R.id_reservation',
                'R.date_debut',
                'R.date_fin',
                'R.statut',
                'R.a_verifier',
                'R.id_equipement',
                'R.id_creneau',
                'est_passee' => Medoo::raw('<R.date_fin> <= NOW()'),
                'E.nom (equipement_nom)',
                'E.localisation (equipement_localisation)',
                'C.libelle_atelier',
            ],
            [
                'R.id_utilisateur' => $idUtilisateur,
                'ORDER' => ['R.date_debut' => 'DESC'],
            ]
        );

        return is_array($rows) ? $rows : [];
    }

    public function hasConfirmedConflict(
        int $idEquipement,
        string $dateDebut,
        string $dateFin,
        int $excludeReservationId
    ): bool {
        return $this->database->has('RESERVATION', [
            'id_equipement' => $idEquipement,
            'statut' => 'CONFIRMEE',
            'id_reservation[!]' => $excludeReservationId,
            'date_debut[<]' => $dateFin,
            'date_fin[>]' => $dateDebut,
        ]);
    }

    /**
     * R3 : réservations marquées « à vérifier » encore actives et non terminées, à traiter par un technicien.
     * panne_active indique si la machine a toujours un incident bloquant OUVERT ou EN_COURS.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAVerifier(): array
    {
        $statement = $this->database->pdo->query(
            "SELECT R.id_reservation, R.date_debut, R.date_fin, R.statut, R.id_equipement,
                    E.nom AS equipement_nom, U.nom AS utilisateur_nom,
                    EXISTS (
                        SELECT 1 FROM INCIDENT I
                        WHERE I.id_equipement = R.id_equipement
                            AND I.est_bloquant = 1
                            AND I.statut IN ('OUVERT', 'EN_COURS')
                    ) AS panne_active
            FROM RESERVATION R
                INNER JOIN EQUIPEMENT E ON E.id_equipement = R.id_equipement
                INNER JOIN UTILISATEUR U ON U.id_utilisateur = R.id_utilisateur
            WHERE R.a_verifier = 1
                AND R.statut IN ('DEMANDEE', 'CONFIRMEE')
                AND R.date_fin > NOW()
            ORDER BY R.date_debut ASC"
        );
        $rows = $statement === false ? [] : $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['panne_active'] = (int) $row['panne_active'] === 1;
        }
        unset($row);

        return $rows;
    }

    /** R3 : vrai si la machine a un incident bloquant actif (même définition que sp_creer_reservation). */
    public function equipementEnPanneBloquante(int $idEquipement): bool
    {
        return $this->database->has('INCIDENT', [
            'id_equipement' => $idEquipement,
            'est_bloquant' => 1,
            'statut' => ['OUVERT', 'EN_COURS'],
        ]);
    }

    /**
     * R3 : le technicien maintient la réservation, le marquage est retiré.
     * Toutes les conditions sont dans l'UPDATE (vérification et écriture en une seule opération) :
     * toujours marquée, active, non passée, et aucune panne bloquante active sur la machine.
     * Retourne false si l'une d'elles n'est plus vraie au moment de l'écriture.
     */
    public function retirerMarquage(int $idReservation): bool
    {
        $statement = $this->database->pdo->prepare(
            "UPDATE RESERVATION R
            SET R.a_verifier = 0
            WHERE R.id_reservation = :id
                AND R.a_verifier = 1
                AND R.statut IN ('DEMANDEE', 'CONFIRMEE')
                AND R.date_fin > NOW()
                AND NOT EXISTS (
                    SELECT 1 FROM INCIDENT I
                    WHERE I.id_equipement = R.id_equipement
                        AND I.est_bloquant = 1
                        AND I.statut IN ('OUVERT', 'EN_COURS')
                )"
        );
        $statement->execute([':id' => $idReservation]);

        return $statement->rowCount() === 1;
    }

    /**
     * R3 : le technicien annule une réservation à vérifier. Le marquage reste comme trace.
     * Conditions dans l'UPDATE : retourne false si la réservation a changé entre-temps.
     */
    public function annulerApresVerification(int $idReservation): bool
    {
        $statement = $this->database->pdo->prepare(
            "UPDATE RESERVATION
            SET statut = 'ANNULEE'
            WHERE id_reservation = :id
                AND a_verifier = 1
                AND statut IN ('DEMANDEE', 'CONFIRMEE')
                AND date_fin > NOW()"
        );
        $statement->execute([':id' => $idReservation]);

        return $statement->rowCount() === 1;
    }

    public function updateStatut(int $idReservation, string $nouveauStatut): void
    {
        $this->database->update(
            'RESERVATION',
            ['statut' => $nouveauStatut],
            ['id_reservation' => $idReservation]
        );
    }
}