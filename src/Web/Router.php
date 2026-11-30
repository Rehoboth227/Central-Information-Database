<?php
declare(strict_types=1);

namespace Cis\Web;

final class Router
{
    /** @var list<array{0:string,1:string,2:callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->routes[] = ['GET', $pattern, $handler];
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->routes[] = ['POST', $pattern, $handler];
    }

    public function dispatch(string $method, string $path): void
    {
        foreach ($this->routes as [$m, $pattern, $handler]) {
            if (preg_match('#^' . $pattern . '$#', $path, $match)) {
                if ($m !== $method) {
                    continue;
                }
                $args = array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY);
                $handler(...$args);
                return;
            }
        }
        throw new HttpError(404, 'Page not found.');
    }

    public static function redirect(string $to): never
    {
        header('Location: ' . $to, true, 303);
        exit;
    }

    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
        exit;
    }
}
