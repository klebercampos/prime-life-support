<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Services;

use App\Helpers\Auth;
use PDO;
use Throwable;

/**
 * Finance is a combinable role. Admin already includes it.
 * user_roles is read when that table exists; until then the session role is enough.
 */
final class StaffAccess
{
    /**
     * @param array<string, mixed> $user
     */
    public static function isAdmin(array $user): bool
    {
        return (string) ($user['role'] ?? '') === Auth::ROLE_ADMIN;
    }

    /**
     * @param array<string, mixed> $user
     */
    public static function seesFinance(PDO $db, array $user): bool
    {
        $role = (string) ($user['role'] ?? '');
        if ($role === Auth::ROLE_ADMIN || $role === Auth::ROLE_FINANCE) {
            return true;
        }

        $userId = (int) ($user['id'] ?? 0);
        if ($userId < 1 || !self::tableExists($db, 'user_roles')) {
            return false;
        }

        try {
            $stmt = $db->prepare(
                'SELECT 1 FROM user_roles WHERE user_id = :id AND role IN (\'finance\', \'admin\') LIMIT 1'
            );
            $stmt->execute(['id' => $userId]);

            return (bool) $stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    private static function tableExists(PDO $db, string $table): bool
    {
        try {
            $stmt = $db->prepare(
                'SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
            );
            $stmt->execute(['t' => $table]);

            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }
}
