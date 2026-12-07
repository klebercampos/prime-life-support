<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Controllers;

use App\Modules\Equipment\Services\EquipmentDuplicates;
use App\Modules\Equipment\Services\EquipmentLookupLimit;
use App\Modules\Equipment\Services\EquipmentPublic;
use App\Modules\Equipment\Services\EquipmentService;
use App\Modules\Equipment\Services\PublicCode;
use App\Modules\Equipment\Services\QrPrefill;
use App\Modules\Equipment\Repositories\EquipmentRepository;
use PDO;

/**
 * Minimal public screen for /abrir. The full portal form is a later prompt.
 */
final class OpenController
{
    public function __construct(
        private readonly PDO $db,
        private readonly array $config
    ) {
    }

    public function show(): void
    {
        $code = trim((string) ($_GET['e'] ?? ''));
        $limit = new EquipmentLookupLimit($this->db);
        if (!$limit->allow(client_ip())) {
            $this->page('limited', null, false);
            return;
        }
        if (!(new QrPrefill($this->config))->enabled()) {
            $this->page('unavailable', null, false);
            return;
        }
        $lookup = (new EquipmentPublic($this->db))->lookup($code);
        if ($lookup['ok'] !== true) {
            $this->page('missing', null, false);
            return;
        }
        $row = PublicCode::isWellFormed($code)
            ? (new EquipmentRepository($this->db))->findActiveByCode($code)
            : null;
        $duplicate = false;
        if ($row !== null) {
            $duplicate = (new EquipmentDuplicates($this->db))->hasOpenTicket((int) $row['id'])['exists'];
        }
        $this->page('form', $lookup, $duplicate, $code);
    }

    /**
     * @param array{ok: true, product_name: string, brand: string, model: string, item_number: string, serial_number: string}|null $equipment
     */
    private function page(string $mode, ?array $equipment, bool $duplicate, string $code = ''): void
    {
        if ($mode === 'limited') {
            http_response_code(429);
        }
        $errors = flash_get('errors', []);
        $old = flash_get('old', []);
        $origins = EquipmentService::PURCHASE_ORIGINS;
        $pageTitle = __('equipment.open.title') . ' | ' . ($this->config['app']['name'] ?? '');
        $currentPath = 'abrir';
        $config = $this->config;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/open.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }
}
