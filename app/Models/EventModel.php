<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — app/Models/EventModel.php                    ║
 * ║  Modèle de gestion des événements                            ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

namespace App\Models;

use Core\Database;
use PDO;

class EventModel
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Insère un nouvel événement sécurisé contre l'injection SQL.
     *
     * @param array $data Données de l'événement
     * @return int ID de l'événement inséré
     */
    public function insertEvent(array $data): int
    {
        // Correction de la Partie 1.2 : Utilisation de requêtes préparées pour bloquer l'injection SQL
        $sql = "INSERT INTO events (title, description, event_date, location, capacity, category, organizer_email, alert_sent, created_at)
                VALUES (:title, :description, :event_date, :location, :capacity, :category, :organizer_email, 0, NOW())";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':title'           => $data['title'],
            ':description'     => $data['description'],
            ':event_date'      => $data['date'],
            ':location'        => $data['location'],
            ':capacity'        => (int)$data['capacity'],
            ':category'        => $data['category'],
            ':organizer_email' => $data['organizer_email']
        ]);

        return (int)$this->db->lastInsertId();
    }

    /**
     * Recherche des événements avec filtres combinables et pagination.
     *
     * @param array $filters Filtres utilisateur (keyword, category, date_from, date_to, has_places, page, per_page)
     * @return array ['events' => [...], 'total' => int]
     */
    public function searchEvents(array $filters): array
    {
        $keyword   = $filters['keyword'] ?? '';
        $category  = $filters['category'] ?? '';
        $dateFrom  = $filters['date_from'] ?? '';
        $dateTo    = $filters['date_to'] ?? '';
        $hasPlaces = (bool)($filters['has_places'] ?? false);
        $tab       = $filters['tab'] ?? 'all'; // 'all' | 'upcoming' | 'full'
        $page      = (int)($filters['page'] ?? 1);
        $perPage   = (int)($filters['per_page'] ?? 6);

        // Sélection de base
        $baseSelect = "SELECT e.id,
                              e.title,
                              e.description,
                              e.event_date,
                              e.location,
                              e.capacity,
                              e.category,
                              e.organizer_email,
                              e.alert_sent,
                              COUNT(r.id)                                  AS registered_count,
                              (e.capacity - COUNT(r.id))                   AS available_places,
                              ROUND(COUNT(r.id) / e.capacity * 100)        AS fill_percentage
                       FROM   events e
                       LEFT JOIN registrations r ON r.event_id = e.id";

        $conditions = [];
        $bindings   = [];

        // 1. Filtre par mot-clé (titre et description)
        if ($keyword !== '') {
            $conditions[] = '(e.title LIKE :keyword OR e.description LIKE :keyword)';
            $bindings[':keyword'] = '%' . $keyword . '%';
        }

        // 2. Filtre par catégorie
        if ($category !== '') {
            $conditions[] = 'e.category = :category';
            $bindings[':category'] = $category;
        }

        // 3. Filtre par date minimale
        if ($dateFrom !== '') {
            $conditions[] = 'e.event_date >= :date_from';
            $bindings[':date_from'] = $dateFrom . ' 00:00:00';
        }

        // 4. Filtre par date maximale
        if ($dateTo !== '') {
            $conditions[] = 'e.event_date <= :date_to';
            $bindings[':date_to'] = $dateTo . ' 23:59:59';
        }

        // 5. Filtre par onglet (tab)
        if ($tab === 'upcoming') {
            $conditions[] = 'e.event_date >= NOW()';
        }

        // Construction du WHERE
        if (!empty($conditions)) {
            $baseSelect .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $baseSelect .= ' GROUP BY e.id';

        // 6. Filtres après agrégation (HAVING)
        $having = [];
        if ($hasPlaces) {
            $having[] = '(e.capacity - COUNT(r.id)) > 0';
        }
        if ($tab === 'full') {
            $having[] = '(e.capacity - COUNT(r.id)) <= 0';
        }

        if (!empty($having)) {
            $baseSelect .= ' HAVING ' . implode(' AND ', $having);
        }

        // Tri par date
        $baseSelect .= ' ORDER BY e.event_date ASC';

        // Calcul du total d'enregistrements (sans pagination) pour la méta-donnée
        $countSql = "SELECT COUNT(*) FROM ($baseSelect) AS count_query";
        $countStmt = $this->db->prepare($countSql);
        $countStmt->execute($bindings);
        $total = (int)$countStmt->fetchColumn();

        // Ajout de la pagination (LIMIT/OFFSET) sécurisée par casting int
        $offset = ($page - 1) * $perPage;
        $baseSelect .= " LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;

        $stmt = $this->db->prepare($baseSelect);
        $stmt->execute($bindings);
        $events = $stmt->fetchAll();

        return [
            'events' => $events,
            'total'  => $total
        ];
    }

    /**
     * Récupère un événement par son ID avec ses stats de remplissage.
     *
     * @param int $id ID de l'événement
     * @return array|false Données de l'événement ou false si non trouvé
     */
    public function getEventById(int $id)
    {
        $sql = "SELECT e.*,
                       COUNT(r.id)                                  AS registered_count,
                       (e.capacity - COUNT(r.id))                   AS available_places,
                       ROUND(COUNT(r.id) / e.capacity * 100)        AS fill_percentage
                FROM   events e
                LEFT JOIN registrations r ON r.event_id = e.id
                WHERE  e.id = :id
                GROUP BY e.id";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Met à jour le flag alert_sent d'un événement.
     *
     * @param int  $eventId
     * @param bool $sent
     */
    public function updateAlertSent(int $eventId, bool $sent): void
    {
        $stmt = $this->db->prepare("UPDATE events SET alert_sent = :sent WHERE id = :id");
        $stmt->execute([
            ':sent' => $sent ? 1 : 0,
            ':id'   => $eventId
        ]);
    }
}
