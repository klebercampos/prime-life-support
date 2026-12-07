<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Repositories;

use PDO;

final class AppSetting
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $stmt = $this->db->prepare('SELECT setting_value FROM app_settings WHERE setting_key = :k LIMIT 1');
        $stmt->execute(['k' => $key]);
        $row = $stmt->fetch();
        if ($row === false) {
            return $default;
        }
        return (string) $row['setting_value'];
    }

    public function getBool(string $key, bool $default = false): bool
    {
        $raw = $this->get($key);
        if ($raw === null) {
            return $default;
        }
        $v = strtolower(trim($raw));
        return in_array($v, ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * @return array<string, string>
     */
    public function getMany(array $keys): array
    {
        if ($keys === []) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach (array_values($keys) as $i => $key) {
            $p = 'k' . $i;
            $placeholders[] = ':' . $p;
            $params[$p] = $key;
        }
        $sql = 'SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('
            . implode(',', $placeholders) . ')';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(string) $row['setting_key']] = (string) $row['setting_value'];
        }
        return $out;
    }

    public function set(string $key, string $value, ?int $userId = null): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO app_settings (setting_key, setting_value, updated_by_user_id)
             VALUES (:k, :v, :u)
             ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_by_user_id = VALUES(updated_by_user_id),
                updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            'k' => $key,
            'v' => $value,
            'u' => $userId,
        ]);
    }

    /**
     * @param array<string, string> $pairs
     */
    public function setMany(array $pairs, ?int $userId = null): void
    {
        foreach ($pairs as $key => $value) {
            $this->set($key, $value, $userId);
        }
    }
}
