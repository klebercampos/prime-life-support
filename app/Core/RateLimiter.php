<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Sliding/fixed-window rate limiter backed by the rate_limits table.
 */
final class RateLimiter
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Record a hit and return whether the key is over the limit.
     *
     * @return array{limited: bool, hits: int, retry_after: int}
     */
    public function hit(string $key, int $maxAttempts, int $windowSeconds): array
    {
        $key = $this->normalizeKey($key);
        $maxAttempts = max(1, $maxAttempts);
        $windowSeconds = max(1, $windowSeconds);
        $now = time();
        $windowStartTs = (int) (floor($now / $windowSeconds) * $windowSeconds);
        $windowStart = gmdate('Y-m-d H:i:s', $windowStartTs);

        $select = $this->db->prepare(
            'SELECT id, hits FROM rate_limits
             WHERE rate_key = :k AND window_seconds = :w AND window_start = :s
             LIMIT 1'
        );
        $select->execute([
            'k' => $key,
            'w' => $windowSeconds,
            's' => $windowStart,
        ]);
        $row = $select->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            $insert = $this->db->prepare(
                'INSERT INTO rate_limits (rate_key, hits, window_start, window_seconds)
                 VALUES (:k, 1, :s, :w)'
            );
            try {
                $insert->execute([
                    'k' => $key,
                    's' => $windowStart,
                    'w' => $windowSeconds,
                ]);
                $hits = 1;
            } catch (\Throwable) {
                // Concurrent insert — fall through to update
                $select->execute([
                    'k' => $key,
                    'w' => $windowSeconds,
                    's' => $windowStart,
                ]);
                $row = $select->fetch(PDO::FETCH_ASSOC);
                if ($row === false) {
                    return ['limited' => false, 'hits' => 1, 'retry_after' => $windowSeconds];
                }
                $hits = $this->increment((int) $row['id'], (int) $row['hits']);
            }
        } else {
            $hits = $this->increment((int) $row['id'], (int) $row['hits']);
        }

        $limited = $hits > $maxAttempts;
        $retryAfter = $limited
            ? max(1, ($windowStartTs + $windowSeconds) - $now)
            : 0;

        return [
            'limited' => $limited,
            'hits' => $hits,
            'retry_after' => $retryAfter,
        ];
    }

    public function tooManyAttempts(string $key, int $maxAttempts, int $windowSeconds): bool
    {
        $key = $this->normalizeKey($key);
        $maxAttempts = max(1, $maxAttempts);
        $windowSeconds = max(1, $windowSeconds);
        $now = time();
        $windowStartTs = (int) (floor($now / $windowSeconds) * $windowSeconds);
        $windowStart = gmdate('Y-m-d H:i:s', $windowStartTs);

        $stmt = $this->db->prepare(
            'SELECT hits FROM rate_limits
             WHERE rate_key = :k AND window_seconds = :w AND window_start = :s
             LIMIT 1'
        );
        $stmt->execute([
            'k' => $key,
            'w' => $windowSeconds,
            's' => $windowStart,
        ]);
        $hits = (int) ($stmt->fetchColumn() ?: 0);

        return $hits >= $maxAttempts;
    }

    public function clear(string $key): void
    {
        $stmt = $this->db->prepare('DELETE FROM rate_limits WHERE rate_key = :k');
        $stmt->execute(['k' => $this->normalizeKey($key)]);
    }

    public function hits(string $key, int $windowSeconds): int
    {
        $key = $this->normalizeKey($key);
        $windowSeconds = max(1, $windowSeconds);
        $windowStartTs = (int) (floor(time() / $windowSeconds) * $windowSeconds);
        $windowStart = gmdate('Y-m-d H:i:s', $windowStartTs);

        $stmt = $this->db->prepare(
            'SELECT hits FROM rate_limits
             WHERE rate_key = :k AND window_seconds = :w AND window_start = :s
             LIMIT 1'
        );
        $stmt->execute([
            'k' => $key,
            'w' => $windowSeconds,
            's' => $windowStart,
        ]);

        return (int) ($stmt->fetchColumn() ?: 0);
    }

    /**
     * Progressive retry-after seconds based on consecutive failures.
     */
    public static function progressiveDelaySeconds(int $failureCount): int
    {
        if ($failureCount <= 0) {
            return 0;
        }
        // 1, 2, 4, 8, 16… capped at 60s
        return min(60, 2 ** max(0, min($failureCount - 1, 5)));
    }

    private function increment(int $id, int $currentHits): int
    {
        $stmt = $this->db->prepare('UPDATE rate_limits SET hits = hits + 1 WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $currentHits + 1;
    }

    private function normalizeKey(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            $key = 'empty';
        }
        return substr($key, 0, 191);
    }
}
