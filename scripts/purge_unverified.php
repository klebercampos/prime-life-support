<?php

declare(strict_types=1);

/**
 * Remove chamados unverified mais velhos que access.purge_hours (padrão 48).
 *
 * Cron sugerido, a cada hora, no usuário do PHP e com o mesmo .env da aplicação:
 *
 *   0 * * * * cd /var/www/prime-support/current && php scripts/purge_unverified.php >> storage/logs/purge_unverified.log 2>&1
 *
 * O script também grava uma linha só com contagens em storage/logs/purge_unverified.log.
 * Essa linha não leva e-mail, nome, telefone nem protocolo.
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Modules\Access\Services\UnverifiedPurge;

$stats = (new UnverifiedPurge(db(), $root))->run();

echo 'purged tickets=' . $stats['tickets'] . ' attachments=' . $stats['attachments'] . PHP_EOL;
