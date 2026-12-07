<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Services;

use PDO;
use Throwable;

/**
 * Personal ticket-list views. Each row belongs to one staff user.
 */
final class SavedViews
{
    private const MAX_PER_USER = 20;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return list<array{id: int, name: string, filters: array<string, mixed>}>
     */
    public function listFor(int $userId): array
    {
        if ($userId < 1 || !$this->tableReady()) {
            return [];
        }
        $stmt = $this->db->prepare(
            'SELECT id, name, filters_json
             FROM dashboard_views
             WHERE user_id = :user_id
             ORDER BY name ASC, id ASC'
        );
        $stmt->execute(['user_id' => $userId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $decoded = json_decode((string) ($row['filters_json'] ?? ''), true);
            $out[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'filters' => is_array($decoded) ? $decoded : [],
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function save(int $userId, string $name, array $filters): bool
    {
        $name = trim($name);
        if ($userId < 1 || $name === '' || strlen($name) > 80 || !$this->tableReady()) {
            return false;
        }
        if (preg_match('/[\x00-\x1F]/', $name) === 1) {
            return false;
        }
        $count = $this->db->prepare('SELECT COUNT(*) FROM dashboard_views WHERE user_id = :user_id');
        $count->execute(['user_id' => $userId]);
        if ((int) $count->fetchColumn() >= self::MAX_PER_USER) {
            return false;
        }
        $json = json_encode(DashboardFilters::stored($filters), JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return false;
        }
        $stmt = $this->db->prepare(
            'INSERT INTO dashboard_views (user_id, name, filters_json) VALUES (:user_id, :name, :filters_json)'
        );

        return $stmt->execute([
            'user_id' => $userId,
            'name' => $name,
            'filters_json' => $json,
        ]);
    }

    public function delete(int $userId, int $id): bool
    {
        if ($userId < 1 || $id < 1 || !$this->tableReady()) {
            return false;
        }
        $stmt = $this->db->prepare('DELETE FROM dashboard_views WHERE id = :id AND user_id = :user_id');

        return $stmt->execute(['id' => $id, 'user_id' => $userId]);
    }

    private function tableReady(): bool
    {
        try {
            $stmt = $this->db->query("SHOW TABLES LIKE 'dashboard_views'");

            return $stmt !== false && (bool) $stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }
}
