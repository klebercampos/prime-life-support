<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Feature flags stored in the settings table.
 * A missing key stays at the default (modules default to enabled).
 */
final class FeatureFlags
{
    public function enabled(string $key, bool $default = true): bool
    {
        if ($key === '') {
            return $default;
        }

        try {
            $value = Settings::get($key, null);
        } catch (Throwable) {
            return $default;
        }

        if ($value === null || $value === '') {
            return $default;
        }

        return !in_array(strtolower($value), ['0', 'false', 'off', 'no'], true);
    }
}
