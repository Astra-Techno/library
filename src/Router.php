<?php

declare(strict_types=1);

namespace Library;

/** Matches "GET /books/{id}" style routes. {id} only matches digits. */
final class Router
{
    /** @var list<array{0: string, 1: string, 2: callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->routes[] = ['GET', $pattern, $handler];
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->routes[] = ['POST', $pattern, $handler];
    }

    /** @return array{0: callable, 1: list<int>}|null */
    public function match(string $method, string $path, bool &$methodMismatch = false): ?array
    {
        foreach ($this->routes as [$m, $pattern, $handler]) {
            $regex = '#^' . preg_replace('#\{[a-z]+\}#', '(\d+)', $pattern) . '$#';
            if (preg_match($regex, $path, $hits)) {
                if ($m !== $method && !($m === 'GET' && $method === 'HEAD')) {
                    $methodMismatch = true;
                    continue;
                }
                return [$handler, array_map('intval', array_slice($hits, 1))];
            }
        }
        return null;
    }
}
