<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

use App\Core\FeatureFlags;

/**
 * feature.qr_prefill. On by default outside production (local and homologation).
 */
final class QrPrefill
{
    public const KEY = 'feature.qr_prefill';

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config)
    {
    }

    public function enabled(): bool
    {
        return (new FeatureFlags())->enabled(self::KEY, $this->defaultOn());
    }

    public function defaultOn(): bool
    {
        $env = strtolower((string) ($this->config['app']['env'] ?? 'local'));

        return !in_array($env, ['production', 'prod'], true);
    }
}
