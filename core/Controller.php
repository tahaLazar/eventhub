<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — core/Controller.php                          ║
 * ║  Contrôleur de base abstrait                                 ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

namespace Core;

abstract class Controller
{
    /**
     * Rend une vue avec des données et inclut automatiquement le header et le footer.
     *
     * @param string $viewPath Chemin de la vue sous app/Views/ (ex: 'events/index')
     * @param array  $data     Données associatives à extraire pour la vue
     */
    protected function render(string $viewPath, array $data = []): void
    {
        // Extrait les variables du tableau associatif dans le scope local
        extract($data);

        $viewsDir = __DIR__ . '/../app/Views';

        // Inclusion du layout d'en-tête commun
        if (file_exists("$viewsDir/layouts/header.php")) {
            require_once "$viewsDir/layouts/header.php";
        }

        // Inclusion de la vue principale
        $viewFile = "$viewsDir/$viewPath.php";
        if (file_exists($viewFile)) {
            require $viewFile;
        } else {
            echo "Vue introuvable : $viewPath";
        }

        // Inclusion du layout de pied de page commun
        if (file_exists("$viewsDir/layouts/footer.php")) {
            require_once "$viewsDir/layouts/footer.php";
        }
    }

    /**
     * Envoie une réponse JSON propre et termine le script.
     *
     * @param array $data       Données à sérialiser
     * @param int   $statusCode Code HTTP de réponse
     */
    protected function json(array $data, int $statusCode = 200): void
    {
        // Enlève tout contenu tamponné potentiel pour éviter du texte corrompu
        if (ob_get_length()) {
            ob_clean();
        }

        header('Content-Type: application/json');
        header('Access-Control-Allow-Origin: *');
        http_response_code($statusCode);
        echo json_encode($data);
        exit;
    }
}
