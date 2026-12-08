<?php

declare(strict_types=1);

use App\Core\Migration;

/**
 * Expand: copy notification homologation keys from app_settings into settings (canonical).
 * Does not remove app_settings (contract / legacy fallback).
 */
return new class extends Migration {
    public function up(PDO $pdo): void
    {
        if (!$this->tableExists($pdo, 'settings')) {
            return;
        }

        $keys = [
            'notifications.enabled',
            'notifications.homologation_mode',
            'notifications.homologation_recipients',
        ];

        if ($this->tableExists($pdo, 'app_settings')) {
            $stmt = $pdo->prepare(
                'SELECT setting_key, setting_value FROM app_settings WHERE setting_key = :k LIMIT 1'
            );
            $exists = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :k LIMIT 1');
            $insert = $pdo->prepare(
                'INSERT INTO settings (`key`, `value`) VALUES (:k, :v)'
            );
            foreach ($keys as $key) {
                $exists->execute(['k' => $key]);
                $current = $exists->fetchColumn();
                if ($current !== false && trim((string) $current) !== '') {
                    continue;
                }
                $stmt->execute(['k' => $key]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row === false) {
                    continue;
                }
                if ($current === false) {
                    $insert->execute([
                        'k' => $key,
                        'v' => (string) $row['setting_value'],
                    ]);
                } else {
                    $upd = $pdo->prepare('UPDATE settings SET `value` = :v WHERE `key` = :k');
                    $upd->execute(['k' => $key, 'v' => (string) $row['setting_value']]);
                }
            }
        }

        // Ensure keys exist with safe defaults when missing.
        $defaults = [
            'notifications.enabled' => '1',
            'notifications.homologation_mode' => '0',
            'notifications.homologation_recipients' => '',
        ];
        $exists = $pdo->prepare('SELECT 1 FROM settings WHERE `key` = :k LIMIT 1');
        $seed = $pdo->prepare(
            'INSERT INTO settings (`key`, `value`) VALUES (:k, :v)'
        );
        foreach ($defaults as $key => $value) {
            $exists->execute(['k' => $key]);
            if ($exists->fetchColumn() === false) {
                $seed->execute(['k' => $key, 'v' => $value]);
            }
        }
    }

    public function down(PDO $pdo): void
    {
        // Contract: do not delete settings keys or app_settings rows in the same delivery.
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
        );
        $stmt->execute(['t' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    }
};
