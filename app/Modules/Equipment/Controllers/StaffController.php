<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Controllers;

use App\Helpers\Auth;
use App\Modules\Equipment\Repositories\EquipmentRepository;
use App\Modules\Equipment\Services\EquipmentHistory;
use App\Modules\Equipment\Services\EquipmentRegistry;
use App\Modules\Equipment\Services\LabelSheet;
use App\Modules\Organizations\Services\OrganizationsService;
use PDO;

final class StaffController
{
    public function __construct(
        private readonly PDO $db,
        private readonly array $config,
        private readonly Auth $auth
    ) {
    }

    public function index(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $repo = new EquipmentRepository($this->db);
        $id = (int) ($_GET['id'] ?? 0);
        $query = trim((string) ($_GET['q'] ?? $_GET['serial'] ?? ''));
        $matches = $query !== '' ? $repo->searchSerial($query, 20) : [];
        if ($id === 0 && count($matches) === 1) {
            $id = $matches[0]['id'];
        }
        $history = new EquipmentHistory($this->db);
        $detail = $id > 0 ? $history->present($id) : null;
        $lines = [];
        if ($detail !== null) {
            foreach ($detail['items'] as $item) {
                $lines[] = [
                    'item' => $item,
                    'label' => $history->lineLabel($item),
                ];
            }
        }
        $organizations = (new OrganizationsService($this->db))->listForStaff();
        $conflicts = $repo->recentConflicts(40);
        $errors = flash_get('errors', []);
        $flash = flash_get('equipment_flash');
        $pageTitle = __('equipment.title') . ' | ' . ($this->config['app']['name'] ?? '');
        $currentPath = 'admin/equipment';
        $config = $this->config;
        $labelWidth = \App\Core\Settings::get(LabelSheet::WIDTH_KEY, (string) LabelSheet::DEFAULT_WIDTH_MM);
        $labelHeight = \App\Core\Settings::get(LabelSheet::HEIGHT_KEY, (string) LabelSheet::DEFAULT_HEIGHT_MM);

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/equipment.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function suggest(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $rows = (new EquipmentRepository($this->db))->searchSerial(trim((string) ($_GET['q'] ?? '')), 8);
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(['suggestions' => $rows], JSON_UNESCAPED_UNICODE);
    }

    public function regenerate(): void
    {
        $user = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $id = (int) ($_POST['id'] ?? 0);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['equipment.error.csrf' => true]);
            $this->back($id);
        }
        $ok = (new EquipmentRegistry($this->db))->regenerate(
            $id,
            isset($user['id']) ? (int) $user['id'] : null,
            isset($user['email']) ? (string) $user['email'] : null,
            client_ip()
        );
        flash_set('equipment_flash', $ok ? 'equipment.flash.regenerated' : 'equipment.error.not_found');
        $this->back($id);
    }

    public function revoke(): void
    {
        $user = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $id = (int) ($_POST['id'] ?? 0);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['equipment.error.csrf' => true]);
            $this->back($id);
        }
        $ok = (new EquipmentRegistry($this->db))->revoke(
            $id,
            isset($user['id']) ? (int) $user['id'] : null,
            isset($user['email']) ? (string) $user['email'] : null,
            client_ip()
        );
        flash_set('equipment_flash', $ok ? 'equipment.flash.revoked' : 'equipment.error.not_found');
        $this->back($id);
    }

    public function assignOrganization(): void
    {
        $user = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $id = (int) ($_POST['id'] ?? 0);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['equipment.error.csrf' => true]);
            $this->back($id);
        }
        $raw = trim((string) ($_POST['organization_id'] ?? ''));
        $organizationId = $raw === '' ? null : (int) $raw;
        $ok = (new EquipmentRegistry($this->db))->assignOrganization(
            $id,
            $organizationId,
            isset($user['id']) ? (int) $user['id'] : null,
            isset($user['email']) ? (string) $user['email'] : null,
            client_ip()
        );
        flash_set('equipment_flash', $ok ? 'equipment.flash.organization' : 'equipment.error.organization');
        $this->back($id);
    }

    public function labels(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['equipment.error.csrf' => true]);
            redirect('/?route=admin/equipment');
        }
        $ids = $_POST['ids'] ?? [];
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        $rows = (new EquipmentRepository($this->db))->labelRows($ids);
        if ($rows === []) {
            flash_set('equipment_flash', 'equipment.flash.labels_empty');
            redirect('/?route=admin/equipment');
        }
        $pdf = (new LabelSheet($this->config))->render($rows);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="equipment-labels.pdf"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo $pdf;
    }

    public function saveLabelSize(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['equipment.error.csrf' => true]);
            redirect('/?route=admin/equipment');
        }
        $width = (float) str_replace(',', '.', trim((string) ($_POST['label_width_mm'] ?? '')));
        $height = (float) str_replace(',', '.', trim((string) ($_POST['label_height_mm'] ?? '')));
        if ($width < 30 || $width > 100 || $height < 20 || $height > 70) {
            flash_set('errors', ['equipment.error.label_size' => true]);
            redirect('/?route=admin/equipment');
        }
        \App\Core\Settings::set(LabelSheet::WIDTH_KEY, (string) $width);
        \App\Core\Settings::set(LabelSheet::HEIGHT_KEY, (string) $height);
        flash_set('equipment_flash', 'equipment.flash.label_size');
        redirect('/?route=admin/equipment');
    }

    private function back(int $id): void
    {
        $url = '/?route=admin/equipment';
        if ($id > 0) {
            $url .= '&id=' . $id;
        }
        redirect($url);
    }
}
