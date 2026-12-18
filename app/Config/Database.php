<?php
declare(strict_types=1);

namespace App\Config;

use PDO;

/**
 * Single shared PDO connection (MySQL, utf8mb4, real prepared statements).
 * Repositories and services receive this PDO instance so they stay testable.
 */
final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                Env::get('DB_HOST', '127.0.0.1'),
                Env::get('DB_PORT', '3306'),
                Env::get('DB_NAME', 'isdadiretso')
            );
            self::$connection = new PDO($dsn, Env::get('DB_USER', 'root'), Env::get('DB_PASS', ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
            self::$connection->exec("SET time_zone = '" . (new \DateTime())->format('P') . "'");
        }
        return self::$connection;
    }
}
