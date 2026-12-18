<?php
declare(strict_types=1);

/**
 * Application bootstrap: autoloader, environment, error handling, session.
 * Included by public/index.php (web + API) and by CLI test scripts.
 */

define('BASE_PATH', dirname(__DIR__));

// Small PSR-4 style autoloader (Composer not required): App\Foo\Bar -> app/Foo/Bar.php
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

App\Config\Env::load(BASE_PATH . '/.env');

date_default_timezone_set(App\Config\Env::get('APP_TIMEZONE', 'Asia/Manila'));

$debug = App\Config\Env::get('APP_ENV', 'production') === 'local';
ini_set('display_errors', $debug ? '1' : '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', BASE_PATH . '/storage/logs/php-error.log');
