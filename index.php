<?php
declare(strict_types=1);

use App\Core\Env;
use App\Core\Request;
use App\Core\Router;

define('BASE_PATH', __DIR__);
require BASE_PATH . '/core/Env.php';
Env::load(BASE_PATH . '/.env');

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) return;
    $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))) . '.php';
    $file = BASE_PATH . DIRECTORY_SEPARATOR . $relative;
    if (is_file($file)) require $file;
});

$origins = array_filter(array_map('trim', explode(',', Env::get('CORS_ORIGINS', 'http://localhost:5173,http://localhost:3000'))));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && in_array($origin, $origins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$router = new Router();
$registerRoutes = require BASE_PATH . '/routes/api.php';
$registerRoutes($router);
$debug = Env::get('APP_DEBUG', 'false') === 'true';
$router->dispatch(Request::capture(), $debug)->send();
