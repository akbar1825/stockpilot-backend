<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, array $handler, array $middleware = []): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', rtrim($pattern, '/') ?: '/') . '$#';
        $this->routes[] = compact('method', 'regex', 'handler', 'middleware');
    }

    public function get(string $p, array $h, array $m = []): void { $this->add('GET', $p, $h, $m); }
    public function post(string $p, array $h, array $m = []): void { $this->add('POST', $p, $h, $m); }
    public function put(string $p, array $h, array $m = []): void { $this->add('PUT', $p, $h, $m); }
    public function patch(string $p, array $h, array $m = []): void { $this->add('PATCH', $p, $h, $m); }
    public function delete(string $p, array $h, array $m = []): void { $this->add('DELETE', $p, $h, $m); }

    public function dispatch(Request $request, bool $debug = false): Response
    {
        try {
            $pathMatched = false;
            foreach ($this->routes as $route) {
                if (!preg_match($route['regex'], $request->path, $matches)) continue;
                $pathMatched = true;
                if ($route['method'] !== $request->method) continue;
                $request->params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                foreach ($route['middleware'] as $middleware) $middleware($request);
                [$class, $method] = $route['handler'];
                $result = (new $class())->$method($request);
                return $result instanceof Response ? $result : Response::ok($result);
            }
            if ($pathMatched) throw new HttpException(405, 'method_not_allowed', 'Metode HTTP tidak diizinkan.');
            throw new HttpException(404, 'not_found', 'Endpoint tidak ditemukan.');
        } catch (HttpException $e) {
            return Response::error($e->status, $e->errorCode, $e->getMessage(), $e->details);
        } catch (\Throwable $e) {
            error_log('[StockPilot] ' . $e::class . ': ' . $e->getMessage());
            return Response::error(500, 'server_error', 'Terjadi kesalahan pada server.', $debug ? ['message' => $e->getMessage()] : []);
        }
    }
}
