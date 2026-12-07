<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Renders the staff/public nav from module manifests.
 * Markup matches the previous hardcoded menu (class, data-i18n, fallback text).
 */
final class Menu
{
    /**
     * @param array<string, mixed>|null $authUser
     */
    public static function render(?array $authUser, string $currentPath): string
    {
        $kernel = app();
        if (!$kernel instanceof Kernel) {
            return '';
        }

        $html = '';
        foreach ($kernel->modules->menuFor($authUser) as $item) {
            $active = self::isActive($item, $currentPath);
            $class = $active ? ' site-nav__link is-current' : ' site-nav__link';
            $href = (string) ($item['href'] ?? '#');
            $key = (string) ($item['label_key'] ?? '');
            $label = (string) ($item['label'] ?? $key);
            $html .= '<a href="' . e($href) . '" class="' . $class . '" data-i18n="' . e($key) . '">'
                . e($label) . '</a>';
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function isActive(array $item, string $currentPath): bool
    {
        $rules = $item['active'] ?? [];
        if (!is_array($rules)) {
            return false;
        }
        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            if (isset($rule['exact']) && $currentPath === (string) $rule['exact']) {
                return true;
            }
            $prefix = (string) ($rule['prefix'] ?? '');
            if ($prefix !== '' && str_starts_with($currentPath, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
