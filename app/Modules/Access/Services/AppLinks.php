<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

/**
 * Builds an absolute access URL. The plain token stays in memory until the e-mail is queued.
 */
final class AppLinks
{
    public static function enter(string $plainToken): string
    {
        $config = function_exists('app_config') ? app_config() : [];
        $base = rtrim((string) ($config['app']['url'] ?? ''), '/');
        if ($base === '') {
            $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
            $base = ($https ? 'https' : 'http') . '://' . $host;
        }

        return $base . '/?route=access/enter&token=' . urlencode($plainToken);
    }
}
