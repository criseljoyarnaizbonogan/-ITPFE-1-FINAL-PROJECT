<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditLogger;
use App\Services\NotificationService;

final class AuthController
{
    private const MAX_ATTEMPTS = 5;
    private const LOCK_MINUTES = 15;

    /** POST /auth/register — customer account, or seller application ("Become a Seller"). */
    public function register(Request $r): never
    {
        $in = $r->all();
        $data = Validator::validate($in, [
            'full_name' => 'required|string|minlen:2|max:150',
            'email' => 'required|email|max:190',
            'phone' => 'required|phone',
            'address' => 'required|string|max:500',
            'password' => 'required|string|minlen:8|max:72',
            'password_confirmation' => 'required|string',
            'role' => 'in:customer,seller',
            'business_name' => 'string|max:150',
            'bio' => 'string|max:1000',
            'latitude' => 'numeric|min:-90|max:90',
            'longitude' => 'numeric|min:-180|max:180',
        ]);
        $errors = [];
        if ($data['password'] !== $data['password_confirmation']) {
            $errors['password_confirmation'] = 'Passwords do not match';
        }
        if (!preg_match('/[A-Za-z]/', $data['password']) || !preg_match('/\d/', $data['password'])) {
            $errors['password'] = 'Password must contain letters and numbers';
        }
        $role = $data['role'] ?? 'customer';
        if ($role === 'seller' && empty($data['business_name'])) {
            $errors['business_name'] = 'Business or fisherfolk group name is required for sellers';
        }
        $db = Database::connection();
        $exists = $db->prepare('SELECT 1 FROM users WHERE email = ?');
        $exists->execute([strtolower($data['email'])]);
        if ($exists->fetchColumn()) {
            $errors['email'] = 'An account with this email already exists';
        }
        if ($errors) {
            throw HttpException::validation($errors);
        }

        $db->beginTransaction();
        $db->prepare('INSERT INTO users (full_name, email, password_hash, phone, address, latitude, longitude, role, account_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$data['full_name'], strtolower($data['email']), password_hash($data['password'], PASSWORD_DEFAULT), $data['phone'], $data['address'],
                $data['latitude'] ?? null, $data['longitude'] ?? null, $role, 'active']);
        $id = (int) $db->lastInsertId();
        if ($role === 'seller') {
            $db->prepare('INSERT INTO seller_profiles (user_id, business_name, bio) VALUES (?, ?, ?)')->execute([$id, $data['business_name'], $data['bio'] ?? null]);
        }
        $db->prepare('INSERT INTO carts (customer_id) VALUES (?)')->execute([$id]);
        $db->commit();

        AuditLogger::log($id, 'auth.registered', 'user', $id, ['role' => $role]);
        NotificationService::notify($id, null, 'welcome', 'Welcome to IsdaDiretso!',
            $role === 'seller'
                ? 'Your seller application was received. You can add listings now; they go live after an administrator verifies your account.'
                : 'Your account is ready. Browse fresh seafood from local fisherfolk and place your first pre-order.');

        $user = Auth::find($id);
        Auth::establishSession($user);
        Response::created(['user' => Auth::publicFields($user), 'csrf_token' => Csrf::token(), 'redirect' => self::home($role)], 'Account created');
    }

    /** POST /auth/login — email or mobile number + password. Issues a session (browser) and optionally an API token. */
    public function login(Request $r): never
    {
        $data = Validator::validate($r->all(), [
            'identifier' => 'required|string|max:190',
            'password' => 'required|string|max:72',
        ]);
        $db = Database::connection();
        $ip = $r->ip();

        $attempts = $db->prepare("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login_failed' AND ip_address = ? AND created_at > NOW() - INTERVAL " . self::LOCK_MINUTES . ' MINUTE');
        $attempts->execute([$ip]);
        if ((int) $attempts->fetchColumn() >= self::MAX_ATTEMPTS) {
            throw new HttpException(429, 'Too many failed login attempts. Please wait ' . self::LOCK_MINUTES . ' minutes and try again.');
        }

        $id = strtolower(trim($data['identifier']));
        $stmt = $db->prepare('SELECT * FROM users WHERE email = ? OR (phone IS NOT NULL AND REPLACE(REPLACE(phone, " ", ""), "-", "") = ?) LIMIT 1');
        $stmt->execute([$id, preg_replace('/[\s\-]/', '', $id)]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($data['password'], $user['password_hash'])) {
            AuditLogger::log($user ? (int) $user['id'] : null, 'auth.login_failed', 'user', $user ? (int) $user['id'] : null);
            // Generic message: do not reveal whether the email exists.
            throw new HttpException(401, 'Incorrect email/mobile number or password');
        }
        if ($user['account_status'] === 'blocked') {
            throw new HttpException(403, 'This account has been blocked. Please contact support.');
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($data['password'], PASSWORD_DEFAULT), $user['id']]);
        }
        $db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);

        Auth::establishSession($user);
        if (Validator::toBool($r->input('remember'))) {
            Auth::issueRememberCookie((int) $user['id']);
        }
        $payload = ['user' => Auth::publicFields($user), 'csrf_token' => Csrf::token(), 'redirect' => self::home($user['role'])];
        if (Validator::toBool($r->input('issue_token'))) {
            $payload['token'] = self::createToken((int) $user['id'], 'login');
        }
        AuditLogger::log((int) $user['id'], 'auth.login', 'user', (int) $user['id']);
        Response::json($payload, 'Logged in');
    }

    /** POST /auth/logout — revokes the bearer token (if any), destroys session and remember-me cookie. */
    public function logout(Request $r): never
    {
        $user = Auth::user($r);
        if ($token = $r->bearerToken()) {
            Database::connection()->prepare('UPDATE api_tokens SET revoked_at = NOW() WHERE token_hash = ?')->execute([hash('sha256', $token)]);
        }
        if ($user) {
            AuditLogger::log($user['id'], 'auth.logout', 'user', $user['id']);
        }
        Auth::logout();
        Response::json(null, 'Logged out');
    }

    public function me(Request $r): never
    {
        $user = Auth::require($r);
        $db = Database::connection();
        if ($user['role'] === 'seller') {
            $s = $db->prepare('SELECT business_name, bio, verification_status FROM seller_profiles WHERE user_id = ?');
            $s->execute([$user['id']]);
            $user['seller_profile'] = $s->fetch() ?: null;
        }
        if ($user['role'] === 'delivery') {
            $s = $db->prepare('SELECT id, vehicle_type, availability_status, service_area FROM delivery_personnel WHERE user_id = ?');
            $s->execute([$user['id']]);
            $user['delivery_profile'] = $s->fetch() ?: null;
        }
        $n = $db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $n->execute([$user['id']]);
        $user['unread_notifications'] = (int) $n->fetchColumn();
        Response::json($user);
    }

    /** PATCH /auth/me — update own profile (name, phone, address, map pin, optional password change). */
    public function updateProfile(Request $r): never
    {
        $user = Auth::require($r);
        $data = Validator::validate($r->all(), [
            'full_name' => 'string|minlen:2|max:150',
            'phone' => 'phone',
            'address' => 'string|max:500',
            'latitude' => 'nullable|numeric|min:-90|max:90',
            'longitude' => 'nullable|numeric|min:-180|max:180',
            'current_password' => 'string',
            'new_password' => 'string|minlen:8|max:72',
            'business_name' => 'string|max:150',
            'bio' => 'string|max:1000',
            'availability_status' => 'in:available,busy,offline',
        ]);
        $db = Database::connection();
        $fields = array_intersect_key($data, array_flip(['full_name', 'phone', 'address', 'latitude', 'longitude']));
        if (!empty($data['new_password'])) {
            $row = Auth::find($user['id']);
            if (empty($data['current_password']) || !password_verify($data['current_password'], $row['password_hash'])) {
                throw HttpException::validation(['current_password' => 'Current password is incorrect']);
            }
            $fields['password_hash'] = password_hash($data['new_password'], PASSWORD_DEFAULT);
        }
        if ($fields) {
            $sets = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($fields)));
            $db->prepare("UPDATE users SET $sets WHERE id = ?")->execute([...array_values($fields), $user['id']]);
        }
        if ($user['role'] === 'seller' && (isset($data['business_name']) || isset($data['bio']))) {
            $db->prepare('UPDATE seller_profiles SET business_name = COALESCE(?, business_name), bio = COALESCE(?, bio) WHERE user_id = ?')
                ->execute([$data['business_name'] ?? null, $data['bio'] ?? null, $user['id']]);
        }
        if ($user['role'] === 'delivery' && isset($data['availability_status'])) {
            $db->prepare('UPDATE delivery_personnel SET availability_status = ? WHERE user_id = ?')->execute([$data['availability_status'], $user['id']]);
        }
        AuditLogger::log($user['id'], 'user.profile_updated', 'user', $user['id'], ['fields' => array_keys($data)]);
        Auth::refresh();
        Response::json(Auth::publicFields(Auth::find($user['id'])), 'Profile updated');
    }

    /** POST /auth/api-tokens — create a bearer token for API clients such as Postman. Shown once. */
    public function createApiToken(Request $r): never
    {
        $user = Auth::require($r);
        $data = Validator::validate($r->all(), ['name' => 'string|max:100', 'expires_in_days' => 'integer|min:1|max:365']);
        $token = self::createToken($user['id'], $data['name'] ?? 'api', (int) ($data['expires_in_days'] ?? 30));
        AuditLogger::log($user['id'], 'auth.api_token_created', 'user', $user['id']);
        Response::created(['token' => $token, 'type' => 'Bearer'], 'Token created. Copy it now; it will not be shown again.');
    }

    private static function createToken(int $userId, string $name, int $days = 30): string
    {
        $token = bin2hex(random_bytes(32));
        Database::connection()->prepare('INSERT INTO api_tokens (user_id, token_name, token_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY))')
            ->execute([$userId, $name, hash('sha256', $token), $days]);
        return $token;
    }

    public static function home(string $role): string
    {
        return match ($role) {
            'seller' => '/seller',
            'delivery' => '/delivery',
            'admin' => '/admin',
            default => '/catalog',
        };
    }
}
