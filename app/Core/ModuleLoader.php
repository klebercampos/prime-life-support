<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Loads app/Modules/*\/module.php in dependency order.
 * A disabled module contributes no routes, no menu items and no listeners.
 */
final class ModuleLoader
{
    /** @var list<array<string, mixed>> */
    private array $modules = [];

    public function load(string $modulesDir, Kernel $kernel): void
    {
        $this->modules = [];
        if (!is_dir($modulesDir)) {
            return;
        }

        $found = [];
        foreach (scandir($modulesDir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $dir = $modulesDir . DIRECTORY_SEPARATOR . $entry;
            $manifestFile = $dir . DIRECTORY_SEPARATOR . 'module.php';
            if (!is_file($manifestFile)) {
                continue;
            }
            $manifest = require $manifestFile;
            if (!is_array($manifest)) {
                throw new RuntimeException('module.php deve retornar um array: ' . $entry);
            }
            $name = (string) ($manifest['name'] ?? '');
            if ($name === '') {
                throw new RuntimeException('Módulo sem name: ' . $entry);
            }
            if (isset($found[$name])) {
                throw new RuntimeException('Nome de módulo repetido: ' . $name);
            }
            $manifest['depends'] = array_values($manifest['depends'] ?? []);
            $manifest['events'] = is_array($manifest['events'] ?? null) ? $manifest['events'] : [];
            $manifest['menu'] = is_array($manifest['menu'] ?? null) ? $manifest['menu'] : [];
            $manifest['permissions'] = is_array($manifest['permissions'] ?? null) ? $manifest['permissions'] : [];
            $manifest['_dir'] = $dir;
            $manifest['_enabled'] = $kernel->flags->enabled((string) ($manifest['flag'] ?? ''), true);
            $found[$name] = $manifest;
        }

        foreach ($this->sorted($found) as $manifest) {
            $this->modules[] = $manifest;
            if ($manifest['_enabled'] !== true) {
                continue;
            }

            $kernel->lang->loadDir($manifest['_dir'] . DIRECTORY_SEPARATOR . 'lang');

            $routes = (string) ($manifest['routes'] ?? '');
            if ($routes !== '' && is_file($routes)) {
                $registrar = require $routes;
                if (is_callable($registrar)) {
                    $registrar($kernel->router, $kernel->container);
                }
            }

            foreach ($manifest['events'] as $event => $listener) {
                if (!is_string($event) || !is_array($listener) || count($listener) !== 2) {
                    continue;
                }
                [$class, $method] = $listener;
                if (!is_string($class) || !is_string($method)) {
                    continue;
                }
                $kernel->events->listen($event, static function (array $payload) use ($kernel, $class, $method): mixed {
                    $instance = $kernel->container->has($class)
                        ? $kernel->container->get($class)
                        : new $class();

                    return $instance->{$method}($payload);
                });
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function modules(): array
    {
        return $this->modules;
    }

    public function enabled(string $name): bool
    {
        foreach ($this->modules as $manifest) {
            if (($manifest['name'] ?? '') === $name) {
                return $manifest['_enabled'] === true;
            }
        }

        return false;
    }

    /**
     * Menu items the current user may see, in display order.
     *
     * @param array<string, mixed>|null $user
     * @return list<array<string, mixed>>
     */
    public function menuFor(?array $user): array
    {
        $items = [];
        foreach ($this->modules as $manifest) {
            if ($manifest['_enabled'] !== true) {
                continue;
            }
            foreach ($manifest['menu'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                if (!$this->allows($item, $user)) {
                    continue;
                }
                $items[] = $item;
            }
        }

        usort($items, static function (array $a, array $b): int {
            $order = ((int) ($a['order'] ?? 0)) <=> ((int) ($b['order'] ?? 0));
            if ($order !== 0) {
                return $order;
            }

            return strcmp((string) ($a['label_key'] ?? ''), (string) ($b['label_key'] ?? ''));
        });

        return $items;
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed>|null $user
     */
    private function allows(array $item, ?array $user): bool
    {
        $permission = (string) ($item['permission'] ?? 'public');
        $roles = [];
        if (is_array($user)) {
            if (isset($user['roles']) && is_array($user['roles'])) {
                foreach ($user['roles'] as $r) {
                    if (is_string($r) && $r !== '') {
                        $roles[] = $r;
                    }
                }
            }
            $primary = (string) ($user['role'] ?? '');
            if ($primary !== '' && !in_array($primary, $roles, true)) {
                $roles[] = $primary;
            }
        }
        $has = static fn (string ...$needed): bool => array_intersect($needed, $roles) !== [];

        return match ($permission) {
            'public' => true,
            'distributor' => $has('distributor'),
            'staff' => $has('admin', 'agent'),
            'operations' => $has('admin', 'agent', 'finance'),
            'admin' => $has('admin'),
            default => false,
        };
    }

    /**
     * @param array<string, array<string, mixed>> $found
     * @return list<array<string, mixed>>
     */
    private function sorted(array $found): array
    {
        $sorted = [];
        $visiting = [];

        $visit = static function (string $name) use (&$visit, &$sorted, &$visiting, $found): void {
            if (isset($sorted[$name])) {
                return;
            }
            if (isset($visiting[$name])) {
                throw new RuntimeException('Ciclo de dependência entre módulos: ' . $name);
            }
            if (!isset($found[$name])) {
                throw new RuntimeException('Módulo dependente não encontrado: ' . $name);
            }
            $visiting[$name] = true;
            foreach ($found[$name]['depends'] as $dependency) {
                $dependency = (string) $dependency;
                if (!isset($found[$dependency])) {
                    throw new RuntimeException(
                        'O módulo ' . $name . ' depende de ' . $dependency . ', que não está instalado.'
                    );
                }
                $visit($dependency);
            }
            unset($visiting[$name]);
            $sorted[$name] = $found[$name];
        };

        foreach (array_keys($found) as $name) {
            $visit($name);
        }

        return array_values($sorted);
    }
}
