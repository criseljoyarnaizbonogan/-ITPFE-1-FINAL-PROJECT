<?php
declare(strict_types=1);

namespace App\Core;

/** Normalised view of the current HTTP request. */
final class Request
{
    public array $params = [];
    private ?array $body = null;

    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        private readonly array $post,
        public readonly array $files,
        private readonly array $server
    ) {
    }

    public static function capture(string $basePath): self
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri = rawurldecode($uri);
        if ($basePath !== '' && str_starts_with($uri, $basePath)) {
            $uri = substr($uri, strlen($basePath));
        }
        // Support index.php/route URLs when mod_rewrite is unavailable.
        if (str_starts_with($uri, '/index.php')) {
            $uri = substr($uri, strlen('/index.php'));
        }
        $path = '/' . trim($uri, '/');

        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        // Method override lets multipart forms (file uploads) act as PATCH/DELETE.
        if ($method === 'POST') {
            $override = $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? ($_POST['_method'] ?? null);
            if (is_string($override) && in_array(strtoupper($override), ['PATCH', 'PUT', 'DELETE'], true)) {
                $method = strtoupper($override);
            }
        }

        return new self($method, $path, $_GET, $_POST, $_FILES, $_SERVER);
    }

    /** JSON body or form fields, merged once. */
    public function all(): array
    {
        if ($this->body === null) {
            $this->body = $this->post;
            $type = $this->server['CONTENT_TYPE'] ?? '';
            if (str_contains($type, 'application/json')) {
                $raw = file_get_contents('php://input') ?: '';
                $decoded = json_decode($raw, true);
                if ($raw !== '' && !is_array($decoded)) {
                    throw new HttpException(400, 'Malformed JSON body');
                }
                $this->body = array_merge($this->body, $decoded ?? []);
            }
            unset($this->body['_method']);
        }
        return $this->body;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    public function query(string $key, mixed $default = null): mixed
    {
        $value = $this->query[$key] ?? $default;
        return $value === '' ? $default : $value;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $this->server[$key] ?? null;
    }

    public function bearerToken(): ?string
    {
        $auth = $this->header('Authorization') ?? ($this->server['REDIRECT_HTTP_AUTHORIZATION'] ?? null);
        if ($auth && preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) {
            return $m[1];
        }
        return null;
    }

    public function ip(): string
    {
        return $this->server['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    public function param(string $key): ?string
    {
        return $this->params[$key] ?? null;
    }

    public function intParam(string $key): int
    {
        return (int) ($this->params[$key] ?? 0);
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/');
    }
}
