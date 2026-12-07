<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Synchronous in-process domain events.
 * Listeners run in registration order and may return a value.
 */
final class EventDispatcher
{
    /** @var array<string, list<callable(array<string, mixed>): mixed>> */
    private array $listeners = [];

    public function listen(string $event, callable $listener): void
    {
        $this->listeners[$event][] = $listener;
    }

    /**
     * @param array<string, mixed> $payload
     * @return list<mixed>
     */
    public function dispatch(string $event, array $payload = []): array
    {
        $results = [];
        foreach ($this->listeners[$event] ?? [] as $listener) {
            $results[] = $listener($payload);
        }

        return $results;
    }

    public function hasListeners(string $event): bool
    {
        return ($this->listeners[$event] ?? []) !== [];
    }
}
