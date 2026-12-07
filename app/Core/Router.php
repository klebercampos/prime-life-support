<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Method + route dispatcher. Routes come from module manifests.
 */
final class Router
{
    /** @var array<string, callable(): void> */
    private array $routes = [];

    public function map(string $method, string $route, callable $handler): void
    {
        $this->routes[$this->key($method, $route)] = $handler;
    }

    public function has(string $method, string $route): bool
    {
        return isset($this->routes[$this->key($method, $route)]);
    }

    /**
     * @return bool true when a handler was found (it may exit via redirect)
     */
    public function dispatch(string $method, string $route): bool
    {
        $key = $this->key($method, $route);
        if (!isset($this->routes[$key])) {
            return false;
        }

        ($this->routes[$key])();

        return true;
    }

    private function key(string $method, string $route): string
    {
        return strtoupper($method) . ' ' . trim($route, '/');
    }
}
