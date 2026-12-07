<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Tiny service container. Factories are singletons.
 */
final class Container
{
    /** @var array<string, callable(self): mixed> */
    private array $factories = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @var array<string, true> */
    private array $building = [];

    public function set(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function has(string $id): bool
    {
        return isset($this->factories[$id]) || array_key_exists($id, $this->instances);
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }
        if (!isset($this->factories[$id])) {
            throw new RuntimeException('Serviço não registrado: ' . $id);
        }
        if (isset($this->building[$id])) {
            throw new RuntimeException('Dependência circular de serviço: ' . $id);
        }

        $this->building[$id] = true;
        try {
            $this->instances[$id] = ($this->factories[$id])($this);
        } finally {
            unset($this->building[$id]);
        }

        return $this->instances[$id];
    }
}
