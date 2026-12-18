<?php
declare(strict_types=1);

/**
 * Front controller for both the website (10 screens) and the REST API (/api/v1).
 * Point your web server document root at this public/ folder, or open
 * http://localhost/isdadiretso/public/ on WampServer/XAMPP.
 */

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\View;

// PHP built-in server (php -S ... public/index.php): let it serve real static files directly.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($file !== __DIR__ . '/' && is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

// Base URL of this front controller, e.g. "" or "/isdadiretso/public".
$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
$basePath = $scriptDir;
// When the project root .htaccess rewrites /isdadiretso/* into public/, the visible URL has no "/public".
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (str_ends_with($basePath, '/public') && !str_starts_with($requestUri, $basePath)) {
    $basePath = substr($basePath, 0, -strlen('/public'));
}
View::$baseUrl = $basePath;
View::$assetUrl = $basePath;

// Security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

Auth::startSession();

$request = Request::capture($basePath);
$router = new Router();
require BASE_PATH . '/routes/api.php';
require BASE_PATH . '/routes/web.php';

try {
    $router->dispatch($request);
} catch (HttpException $e) {
    if ($request->isApi()) {
        Response::error($e->getMessage(), $e->status, $e->errors);
    }
    http_response_code($e->status);
    $screen = 'error';
    $title = $e->status === 404 ? 'Page not found' : 'Something went wrong';
    $message = $e->getMessage();
    $user = Auth::user();
    require BASE_PATH . '/resources/views/layouts/app.php';
} catch (\Throwable $e) {
    error_log((string) $e);
    $debug = App\Config\Env::get('APP_ENV') === 'local';
    if ($request->isApi()) {
        Response::error($debug ? $e->getMessage() : 'An unexpected error occurred. Please try again.', 500);
    }
    http_response_code(500);
    $screen = 'error';
    $title = 'Something went wrong';
    $message = $debug ? $e->getMessage() : 'An unexpected error occurred. Please try again.';
    $user = null;
    require BASE_PATH . '/resources/views/layouts/app.php';
}
