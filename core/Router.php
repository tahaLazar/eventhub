<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — core/Router.php                              ║
 * ║  Routeur minimaliste avec support de sous-dossiers           ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

namespace Core;

class Router
{
    private $routes = [];

    /**
     * Enregistre une route GET.
     *
     * @param string $path    Chemin relatif (ex: '/api/events')
     * @param string $handler Contrôleur et action (ex: 'ApiController@events')
     */
    public function get(string $path, string $handler): void
    {
        $this->routes['GET'][$path] = $handler;
    }

    /**
     * Enregistre une route POST.
     *
     * @param string $path    Chemin relatif (ex: '/api/register')
     * @param string $handler Contrôleur et action (ex: 'ApiController@register')
     */
    public function post(string $path, string $handler): void
    {
        $this->routes['POST'][$path] = $handler;
    }

    /**
     * Analyse la requête courante et appelle l'action appropriée.
     */
    public function dispatch(): void
    {
        $requestMethod = $_SERVER['REQUEST_METHOD'];
        $requestUri    = $_SERVER['REQUEST_URI'];
        
        // Extrait le chemin sans la query string (?foo=bar)
        $path = parse_url($requestUri, PHP_URL_PATH);
        
        // Détecte et retire le dossier parent de l'URL pour supporter XAMPP (ex: /examen/mvp/public/)
        $scriptName = $_SERVER['SCRIPT_NAME'];
        $basePath   = dirname($scriptName); // /examen/mvp/public
        
        if (strpos($path, $basePath) === 0) {
            $path = substr($path, strlen($basePath));
        }
        
        // Normalise le chemin
        $path = '/' . trim($path, '/');
        
        if (!isset($this->routes[$requestMethod])) {
            $this->abort404("Méthode $requestMethod non supportée.");
            return;
        }

        $handler = null;
        if (isset($this->routes[$requestMethod][$path])) {
            $handler = $this->routes[$requestMethod][$path];
        }

        if (!$handler) {
            $this->abort404("Route non définie pour $requestMethod $path");
            return;
        }

        // Le format attendu du handler est "ControllerClass@method"
        list($controllerName, $method) = explode('@', $handler);
        $fullControllerClass = "\\App\\Controllers\\" . $controllerName;

        if (!class_exists($fullControllerClass)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => "Contrôleur $fullControllerClass introuvable."]);
            return;
        }

        $controllerInstance = new $fullControllerClass();

        if (!method_exists($controllerInstance, $method)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => "Action $method introuvable dans $fullControllerClass."]);
            return;
        }

        // Exécute l'action
        $controllerInstance->$method();
    }

    /**
     * Termine l'exécution en retournant une erreur 404.
     */
    private function abort404(string $msg = 'Ressource introuvable.'): void
    {
        error_log('[Router 404] ' . $msg);
        http_response_code(404);
        
        // Détecte si c'est une requête API
        if (strpos($_SERVER['REQUEST_URI'], '/api/') !== false) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $msg]);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            echo "<h1>404 - Page introuvable</h1><p>" . htmlspecialchars($msg) . "</p>";
        }
        exit;
    }
}
