<?php
declare(strict_types=1);

namespace App\Core;

/** Renders screens inside the shared layout and provides URL/escaping helpers for templates. */
final class View
{
    public static string $baseUrl = '';
    public static string $assetUrl = '';

    public static function url(string $path = '/'): string
    {
        return self::$baseUrl . ($path === '/' ? '/' : '/' . ltrim($path, '/'));
    }

    public static function asset(string $path): string
    {
        $file = BASE_PATH . '/public/' . ltrim($path, '/');
        $v = is_file($file) ? '?v=' . filemtime($file) : '';
        return self::$assetUrl . '/' . ltrim($path, '/') . $v;
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . self::url($path));
        exit;
    }

    /** Render a screen; enforces login/role on the server so hidden links are not the only protection. */
    public static function screen(string $name, string $title, array $roles = [], bool $guestOnly = false, array $data = []): never
    {
        $user = Auth::user();
        if ($guestOnly && $user) {
            self::redirect(\App\Controllers\AuthController::home($user['role']));
        }
        if ($roles && !$user) {
            $next = $_SERVER['REQUEST_URI'] ?? '/';
            header('Location: ' . self::url('/login') . '?next=' . rawurlencode($next));
            exit;
        }
        if ($roles && !in_array($user['role'], $roles, true)) {
            http_response_code(403);
            $name = 'forbidden';
            $title = 'Access denied';
        }
        $screen = $name;
        extract($data, EXTR_SKIP);
        header('Content-Type: text/html; charset=utf-8');
        require BASE_PATH . '/resources/views/layouts/app.php';
        exit;
    }
}
