<?php
declare(strict_types=1);

namespace App\Core;

use App\Config\Database;
use App\Config\Env;

/**
 * Authentication:
 *  - Browser: PHP session ($_SESSION['user_id'], ['role'], ['full_name']) after login.
 *  - Remember me: cookie "isdadiretso_remember" = selector:validator, only a SHA-256 hash is stored.
 *  - API clients: "Authorization: Bearer <token>", only a SHA-256 hash is stored in api_tokens.
 */
final class Auth
{
    public const REMEMBER_COOKIE = 'isdadiretso_remember';
    private static array|false|null $user = null;

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('ISDASESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => Env::bool('SESSION_SECURE'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /** Current user row (without password hash) or null. */
    public static function user(?Request $request = null): ?array
    {
        if (self::$user !== null) {
            return self::$user ?: null;
        }
        self::$user = false;

        if ($request && ($token = $request->bearerToken())) {
            $stmt = Database::connection()->prepare(
                'SELECT u.* FROM api_tokens t JOIN users u ON u.id = t.user_id
                  WHERE t.token_hash = ? AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at > NOW())'
            );
            $stmt->execute([hash('sha256', $token)]);
            $row = $stmt->fetch();
            if ($row && $row['account_status'] === 'active') {
                Database::connection()->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE token_hash = ?')
                    ->execute([hash('sha256', $token)]);
                return self::$user = self::publicFields($row);
            }
            throw new HttpException(401, 'Invalid or expired API token');
        }

        if (!empty($_SESSION['user_id'])) {
            $row = self::find((int) $_SESSION['user_id']);
            if ($row && $row['account_status'] !== 'blocked') {
                return self::$user = self::publicFields($row);
            }
            self::logout();
            return null;
        }

        if (!empty($_COOKIE[self::REMEMBER_COOKIE])) {
            $row = self::userFromRememberCookie($_COOKIE[self::REMEMBER_COOKIE]);
            if ($row) {
                self::establishSession($row);
                return self::$user = self::publicFields($row);
            }
            self::clearRememberCookie();
        }
        return null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function refresh(): void
    {
        self::$user = null;
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function establishSession(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        self::$user = self::publicFields($user);
    }

    public static function issueRememberCookie(int $userId): void
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        Database::connection()->prepare(
            'INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))'
        )->execute([$userId, $selector, hash('sha256', $validator)]);

        setcookie(self::REMEMBER_COOKIE, $selector . ':' . $validator, [
            'expires' => time() + 60 * 60 * 24 * 30,
            'path' => '/',
            'secure' => Env::bool('SESSION_SECURE'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function userFromRememberCookie(string $cookie): ?array
    {
        if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
            return null;
        }
        $db = Database::connection();
        $stmt = $db->prepare('SELECT * FROM remember_tokens WHERE selector = ? AND expires_at > NOW()');
        $stmt->execute([$m[1]]);
        $token = $stmt->fetch();
        if (!$token || !hash_equals($token['validator_hash'], hash('sha256', $m[2]))) {
            return null;
        }
        // Rotate the token on every use to limit replay of a stolen cookie.
        $db->prepare('DELETE FROM remember_tokens WHERE id = ?')->execute([$token['id']]);
        $user = self::find((int) $token['user_id']);
        if (!$user || $user['account_status'] === 'blocked') {
            return null;
        }
        self::issueRememberCookie((int) $user['id']);
        return $user;
    }

    public static function clearRememberCookie(): void
    {
        if (!empty($_COOKIE[self::REMEMBER_COOKIE])) {
            $selector = explode(':', (string) $_COOKIE[self::REMEMBER_COOKIE])[0];
            Database::connection()->prepare('DELETE FROM remember_tokens WHERE selector = ?')->execute([$selector]);
        }
        setcookie(self::REMEMBER_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        unset($_COOKIE[self::REMEMBER_COOKIE]);
    }

    public static function logout(): void
    {
        self::clearRememberCookie();
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_unset();
            session_destroy();
        }
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/']);
        self::$user = false;
    }

    public static function require(Request $request, array $roles = []): array
    {
        $user = self::user($request);
        if (!$user) {
            throw new HttpException(401, 'Authentication required');
        }
        if ($roles && !in_array($user['role'], $roles, true)) {
            throw HttpException::forbidden();
        }
        return $user;
    }

    public static function publicFields(array $user): array
    {
        unset($user['password_hash']);
        $user['id'] = (int) $user['id'];
        return $user;
    }
}
