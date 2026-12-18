<?php
declare(strict_types=1);

namespace App\Core;

/**
 * CSRF protection for browser (session-cookie) requests.
 * The token is printed in a <meta> tag and sent back by app.js in the X-CSRF-Token header.
 * Requests authenticated with a Bearer token are not cookie-based and are exempt.
 */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verify(Request $request): void
    {
        if ($request->bearerToken() !== null) {
            return;
        }
        // Only cookie-bearing (browser) requests can be forged cross-site.
        if (!isset($_COOKIE[session_name()])) {
            return;
        }
        $sent = $request->header('X-CSRF-Token') ?? ($request->all()['_csrf'] ?? '');
        if (!is_string($sent) || $sent === '' || !hash_equals(self::token(), $sent)) {
            throw new HttpException(419, 'Your session expired or the security token is invalid. Refresh the page and try again.');
        }
    }
}
