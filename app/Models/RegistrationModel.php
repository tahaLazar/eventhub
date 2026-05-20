<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — app/Models/RegistrationModel.php             ║
 * ║  Modèle de gestion des inscriptions                          ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

namespace App\Models;

use Core\Database;
use PDO;

class RegistrationModel
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Inscrit un participant à un événement.
     *
     * @param int    $eventId
     * @param string $name
     * @param string $email
     * @param string $token
     * @return int ID de l'inscription
     */
    public function createRegistration(int $eventId, string $name, string $email, string $token): int
    {
        $sql = "INSERT INTO registrations (event_id, name, email, token, registered_at)
                VALUES (:event_id, :name, :email, :token, NOW())";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':event_id' => $eventId,
            ':name'     => $name,
            ':email'    => $email,
            ':token'    => $token
        ]);

        return (int)$this->db->lastInsertId();
    }

    /**
     * Supprime une inscription via son token (désinscription).
     *
     * @param string $token
     * @return array|false Données de l'inscription supprimée avec infos événement, ou false
     */
    public function deleteRegistrationByToken(string $token)
    {
        // Récupère l'inscription et les infos de l'événement associé avant suppression
        $sql = "SELECT r.id, r.event_id, r.email, r.name, e.title, e.capacity, e.alert_sent
                FROM registrations r
                JOIN events e ON r.event_id = e.id
                WHERE r.token = :token";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':token' => $token]);
        $registration = $stmt->fetch();

        if ($registration) {
            $deleteStmt = $this->db->prepare("DELETE FROM registrations WHERE token = :token");
            $deleteStmt->execute([':token' => $token]);
            return $registration;
        }

        return false;
    }

    /**
     * Vérifie si un email est déjà inscrit à un événement donné.
     *
     * @param int    $eventId
     * @param string $email
     * @return bool
     */
    public function isUserRegistered(int $eventId, string $email): bool
    {
        $sql = "SELECT id FROM registrations WHERE event_id = :event_id AND email = :email";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':event_id' => $eventId,
            ':email'    => $email
        ]);
        return (bool)$stmt->fetch();
    }

    /**
     * Récupère la liste des inscrits pour un événement triés par ordre alphabétique (Partie 3.2).
     *
     * @param int $eventId
     * @return array
     */
    public function getRegistrationsByEventId(int $eventId): array
    {
        $sql = "SELECT * FROM registrations WHERE event_id = :event_id ORDER BY name ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':event_id' => $eventId]);
        return $stmt->fetchAll();
    }

    /**
     * Récupère les statistiques de remplissage pour le dashboard temps réel (Partie 4.2).
     *
     * @return array
     */
    public function getDashboardStats(): array
    {
        // 1. Nombre total d'inscrits
        $totalRegistered = (int)$this->db->query("SELECT COUNT(*) FROM registrations")->fetchColumn();

        // 2. Nouveaux inscrits sur les dernières 24h
        $newLast24h = (int)$this->db->query(
            "SELECT COUNT(*) FROM registrations WHERE registered_at >= NOW() - INTERVAL 1 DAY"
        )->fetchColumn();

        // 3. Nombre d'alertes 80% envoyées (depuis mail_logs)
        $alertCount = (int)$this->db->query(
            "SELECT COUNT(*) FROM mail_logs WHERE type = 'capacity_alert'"
        )->fetchColumn();

        // 4. Taux de remplissage moyen global
        $avgFillSql = "SELECT ROUND(AVG(fill_percentage)) FROM (
                            SELECT (COUNT(r.id) / e.capacity * 100) AS fill_percentage
                            FROM events e
                            LEFT JOIN registrations r ON r.event_id = e.id
                            GROUP BY e.id
                       ) AS temp";
        $avgFillPct = (int)$this->db->query($avgFillSql)->fetchColumn();

        // 5. Top 3 des événements les plus remplis (Partie 4.2)
        $top3Sql = "SELECT e.id,
                           e.title,
                           e.capacity,
                           COUNT(r.id) AS registered_count,
                           ROUND(COUNT(r.id) / e.capacity * 100) AS fill_percentage
                    FROM events e
                    LEFT JOIN registrations r ON r.event_id = e.id
                    GROUP BY e.id
                    ORDER BY fill_percentage DESC, registered_count DESC
                    LIMIT 3";
        $top3 = $this->db->query($top3Sql)->fetchAll();

        return [
            'summary' => [
                'total_registered' => $totalRegistered,
                'new_last_24h'     => $newLast24h,
                'alert_count'      => $alertCount,
                'avg_fill_pct'     => $avgFillPct ?: 0,
            ],
            'top3' => $top3
        ];
    }
}
