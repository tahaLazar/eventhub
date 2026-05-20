<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — core/Database.php                            ║
 * ║  Connexion Singleton PDO à la base de données                ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

namespace Core;

use PDO;
use PDOException;

class Database
{
    private static $instance = null;
    private $pdo;

    /**
     * Constructeur privé pour empêcher l'instanciation directe (Singleton).
     */
    private function __construct()
    {
        $host    = '127.0.0.1';
        $port    = '3307'; // Utilise le port 3307 configuré sur cette machine
        $db      = 'eventhub_db';
        $user    = 'root';
        $pass    = '';
        $charset = 'utf8mb4';

        $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // Désactive la simulation pour de vraies requêtes préparées côté serveur
        ];

        try {
            $this->pdo = new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            error_log('[EventHub] DB Connection failed: ' . $e->getMessage());
            http_response_code(500);
            header('Content-Type: application/json');
            die(json_encode([
                'success' => false,
                'error'   => 'Erreur de connexion à la base de données.'
            ]));
        }
    }

    /**
     * Retourne l'unique instance de la classe Database.
     *
     * @return Database
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Retourne l'objet de connexion PDO.
     *
     * @return PDO
     */
    public function getConnection(): PDO
    {
        return $this->pdo;
    }

    /**
     * Empêche le clonage et la désérialisation de l'instance.
     */
    private function __clone() {}
    public function __wakeup() {}
}
