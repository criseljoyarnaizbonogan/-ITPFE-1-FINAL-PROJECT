<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Minimal router. Routes map METHOD + /path/{param} to [Controller::class, 'method'].
 * Options: 'auth' => true, 'roles' => ['admin', ...].
 */
final class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, array|\Closure $handler, array $options = []): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', rtrim($pattern, '/') ?: '/') . '$#';
        $this->routes[] = compact('method', 'pattern', 'regex', 'handler', 'options');
    }

    public function get(string $p, array|\Closure $h, array $o = []): void { $this->add('GET', $p, $h, $o); }
    public function post(string $p, array|\Closure $h, array $o = []): void { $this->add('POST', $p, $h, $o); }
    public function patch(string $p, array|\Closure $h, array $o = []): void { $this->add('PATCH', $p, $h, $o); }
    public function delete(string $p, array|\Closure $h, array $o = []): void { $this->add('DELETE', $p, $h, $o); }

    public function dispatch(Request $request): mixed
    {
        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $m)) {
                continue;
            }
            $pathMatched = true;
            $method = $request->method === 'PUT' ? 'PATCH' : $request->method;
            if ($route['method'] !== $method && !($route['method'] === 'GET' && $method === 'HEAD')) {
                continue;
            }
            $request->params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            $this->applyMiddleware($request, $route['options']);

            $handler = $route['handler'];
            if ($handler instanceof \Closure) {
                return $handler($request);
            }
            [$class, $action] = $handler;
            return (new $class())->$action($request);
        }
        throw $pathMatched ? new HttpException(405, 'Method not allowed') : HttpException::notFound('Endpoint not found');
    }

    private function applyMiddleware(Request $request, array $options): void
    {
        if (!empty($options['auth']) || !empty($options['roles'])) {
            $user = Auth::user($request);
            if (!$user) {
                throw new HttpException(401, 'Authentication required');
            }
            if (!empty($options['roles']) && !in_array($user['role'], $options['roles'], true)) {
                throw HttpException::forbidden();
            }
        }
        // CSRF applies to state-changing requests authenticated by the browser session.
        if (in_array($request->method, ['POST', 'PATCH', 'PUT', 'DELETE'], true) && empty($options['no_csrf'])) {
            Csrf::verify($request);
        }
    }
}
