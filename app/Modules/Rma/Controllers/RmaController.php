<?php

declare(strict_types=1);

namespace App\Modules\Rma\Controllers;

use App\Core\AuditLog;
use App\Helpers\Auth;
use App\Helpers\Visibility;
use App\Models\Organization;
use App\Models\Rma;
use App\Models\RmaItem;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Modules\Dashboard\Services\StaffAccess;
use PDO;
use Throwable;

final class RmaController
{
    public function __construct(
        private readonly PDO $db,
        private readonly array $config,
        private readonly Auth $auth
    ) {
    }

    public function create(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $ticketId = (int) ($_GET['ticket_id'] ?? 0);
        $ticketModel = new Ticket($this->db);
        $ticket = $ticketId > 0 ? $ticketModel->findById($ticketId) : null;

        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $rmaModel = new Rma($this->db);
        $existing = $rmaModel->findByTicketId($ticketId);
        $previewNumber = $rmaModel->generateNumber();
        $reasonCodes = Rma::REASON_CODES;
        $actions = Rma::ACTIONS;
        $agents = Ticket::AGENTS;
        $statuses = Rma::STATUSES;
        $company = $this->config['company'] ?? [];
        $organizations = (new Organization($this->db))->list(null, true);
        $suggestedOrgId = (int) ($ticket['end_customer_organization_id']
            ?? $ticket['distributor_organization_id']
            ?? 0);
        $errors = flash_get('errors', []);
        $old = flash_get('old', []);

        $pageTitle = 'Gerar RMA | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/create_rma.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function preview(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $ticket = (new Ticket($this->db))->findById($ticketId);
        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $orgId = (int) ($_POST['company_organization_id'] ?? 0);
        $organization = $orgId > 0 ? (new Organization($this->db))->findById($orgId) : null;
        $overrides = [
            'company_name' => trim((string) ($_POST['snapshot_company_name'] ?? '')),
            'account_number' => trim((string) ($_POST['snapshot_account_number'] ?? '')),
            'requested_by' => trim((string) ($_POST['snapshot_requested_by'] ?? '')),
            'email' => trim((string) ($_POST['snapshot_email'] ?? '')),
            'phone' => trim((string) ($_POST['snapshot_phone'] ?? '')),
            'address' => trim((string) ($_POST['snapshot_address'] ?? '')),
            'city' => trim((string) ($_POST['snapshot_city'] ?? '')),
            'state' => trim((string) ($_POST['snapshot_state'] ?? '')),
            'zip_code' => trim((string) ($_POST['snapshot_zip_code'] ?? '')),
        ];
        $snapshot = Rma::buildSnapshot($organization, $ticket, $overrides);
        $items = $this->parseItems($_POST, $ticket);
        $data = $this->buildIssueData($_POST, $ticketId, $organization, $snapshot, $items);
        $errors = $this->validateIssue($data, $snapshot, $items);
        if ($errors !== []) {
            flash_set('errors', $errors);
            flash_set('old', array_merge($data, $overrides, ['company_organization_id' => $orgId, 'items' => $items]));
            redirect('/?route=rma/create&ticket_id=' . $ticketId);
        }

        $_SESSION['rma_preview'] = ['data' => $data, 'items' => $items];
        $rma = array_merge($data, ['id' => 0, 'rma_number' => $data['rma_number_preview'], 'protocol' => $ticket['protocol']]);
        $versions = [];
        $reasonCodes = Rma::REASON_CODES;
        $statuses = Rma::STATUSES;
        $company = $this->config['company'] ?? [];
        $flash = null;
        $errors = [];
        $pageTitle = 'Preview RMA | Prime Life Science';
        $currentPath = 'admin';
        $config = $this->config;
        $printMode = false;
        $previewMode = true;
        $canEditFinance = false;
        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/print_rma.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function store(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findById($ticketId);

        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $preview = $_SESSION['rma_preview'] ?? null;
        if (is_array($preview) && (int) (($preview['data']['ticket_id'] ?? 0)) === $ticketId && !isset($_POST['item_reason_code'])) {
            $data = is_array($preview['data'] ?? null) ? $preview['data'] : [];
            $items = is_array($preview['items'] ?? null) ? $preview['items'] : [];
            $orgId = (int) ($data['company_organization_id'] ?? 0);
            $overrides = [];
            $snapshot = is_array($data['snapshot'] ?? null) ? $data['snapshot'] : [];
        } else {
            $orgId = (int) ($_POST['company_organization_id'] ?? 0);
            $orgModel = new Organization($this->db);
            $organization = $orgId > 0 ? $orgModel->findById($orgId) : null;

            $overrides = [
                'company_name' => trim((string) ($_POST['snapshot_company_name'] ?? '')),
                'account_number' => trim((string) ($_POST['snapshot_account_number'] ?? '')),
                'requested_by' => trim((string) ($_POST['snapshot_requested_by'] ?? '')),
                'email' => trim((string) ($_POST['snapshot_email'] ?? '')),
                'phone' => trim((string) ($_POST['snapshot_phone'] ?? '')),
                'fax' => trim((string) ($_POST['snapshot_fax'] ?? '')),
                'address' => trim((string) ($_POST['snapshot_address'] ?? '')),
                'city' => trim((string) ($_POST['snapshot_city'] ?? '')),
                'state' => trim((string) ($_POST['snapshot_state'] ?? '')),
                'zip_code' => trim((string) ($_POST['snapshot_zip_code'] ?? '')),
            ];

            $snapshot = Rma::buildSnapshot($organization, $ticket, $overrides);
            $items = $this->parseItems($_POST, $ticket);

            $data = $this->buildIssueData($_POST, $ticketId, $organization, $snapshot, $items);
        }

        // Header mirrors first item for legacy columns
        $first = $items[0] ?? null;
        if ($first !== null) {
            $data['quantity'] = $first['quantity'];
            $data['po_number'] = $first['po_number'] ?? '';
            $data['reason_code'] = $first['reason_code'];
            $data['action_required'] = $first['action_required'];
        } else {
            $data['quantity'] = 1;
            $data['po_number'] = '';
            $data['reason_code'] = (int) ($_POST['reason_code'] ?? 0);
            $data['action_required'] = trim((string) ($_POST['action_required'] ?? 'Repair'));
        }

        $errors = $this->validateIssue($data, $snapshot, $items);
        if ($errors !== []) {
            flash_set('errors', $errors);
            flash_set('old', array_merge($data, $overrides, ['company_organization_id' => $orgId, 'items' => $items]));
            redirect('/?route=rma/create&ticket_id=' . $ticketId);
        }

        $rmaModel = new Rma($this->db);
        $itemModel = new RmaItem($this->db);
        $eventModel = new TicketEvent($this->db);

        try {
            $this->db->beginTransaction();

            $rmaNumber = $rmaModel->reserveNextNumber();
            $rmaId = $rmaModel->create(array_merge($data, [
                'rma_number' => $rmaNumber,
                'comments' => $data['special_comments'],
            ]));

            foreach ($items as $i => $item) {
                $itemModel->create([
                    'rma_id' => $rmaId,
                    'line_number' => $i + 1,
                    'quantity' => $item['quantity'],
                    'item_number' => $item['item_number'],
                    'description' => $item['description'],
                    'po_number' => $item['po_number'],
                    'serial_number' => $item['serial_number'],
                    'reason_code' => $item['reason_code'],
                    'action_required' => $item['action_required'],
                    'replacement_serial_number' => $item['replacement_serial_number'] ?? null,
                ]);
            }

            if (empty($ticket['assigned_to'])) {
                $ticketModel->assignTo($ticketId, $data['processed_by']);
            }

            $ticketModel->addMessage(
                $ticketId,
                'AGENT',
                $data['processed_by'],
                __('tickets.message.rma_note', [
                    'rma_number' => $rmaNumber,
                    'company' => (string) $snapshot['company_name'],
                    'items' => (string) count($items),
                    'actions' => implode(', ', array_unique(array_column($items, 'action_required'))),
                ]),
                true,
                Visibility::PRIVATE_INTERNAL
            );

            $eventModel->record(
                $ticketId,
                'rma_issued',
                'RMA ' . $rmaNumber . ' issued',
                'agent',
                $data['processed_by'],
                Visibility::ALL_PARTICIPANTS,
                ['rma_id' => $rmaId, 'rma_number' => $rmaNumber, 'items' => count($items)]
            );

            (new AuditLog($this->db))->record(
                'rma_issued',
                'rma',
                (string) $rmaId,
                null,
                'rma_number=' . $rmaNumber . '; ticket_id=' . $ticketId . '; items=' . count($items)
                    . (!empty($data['return_address_override']) ? '; return_override=1; reason=' . (string) ($data['return_address_override_reason'] ?? '') : ''),
                (int) ($authUser['id'] ?? 0),
                (string) ($authUser['email'] ?? ''),
                client_ip()
            );

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            flash_set('errors', ['rma.error.save' => true]);
            flash_set('old', array_merge($data, $overrides, ['company_organization_id' => $orgId, 'items' => $items]));
            redirect('/?route=rma/create&ticket_id=' . $ticketId);
        }

        domain_event('rma.issued', [
            'rma_id' => $rmaId,
            'rma_number' => $rmaNumber,
            'ticket_id' => $ticketId,
        ]);
        unset($_SESSION['rma_preview']);

        redirect('/?route=rma/print&id=' . $rmaId);
    }

    public function revise(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_FINANCE]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $sourceId = (int) ($_POST['rma_id'] ?? 0);
        $reason = trim((string) ($_POST['revision_reason'] ?? ''));
        $rmaModel = new Rma($this->db);
        $itemModel = new RmaItem($this->db);
        $source = $sourceId > 0 ? $rmaModel->findById($sourceId) : null;

        if ($source === null) {
            flash_set('errors', ['rma.error.not_found' => true]);
            redirect('/?route=admin');
        }
        if ($reason === '') {
            flash_set('errors', ['rma.error.revision_reason' => true]);
            redirect('/?route=rma/print&id=' . $sourceId);
        }

        $items = $itemModel->listByRma($sourceId);
        $parentRoot = !empty($source['parent_rma_id']) ? (int) $source['parent_rma_id'] : (int) $source['id'];
        $newVersion = ((int) ($source['version'] ?? 1)) + 1;

        try {
            $this->db->beginTransaction();
            // Keep same rma_number for document continuity; store as new row/version
            $newId = $rmaModel->create([
                'rma_number' => (string) $source['rma_number'] . '-v' . $newVersion,
                'ticket_id' => (int) $source['ticket_id'],
                'company_organization_id' => $source['company_organization_id'] ?? null,
                'snapshot' => $source['snapshot'] ?? null,
                'date_issued' => date('Y-m-d'),
                'processed_by' => (string) ($authUser['name'] ?? $source['processed_by']),
                'attention_to' => $source['attention_to'] ?? 'Decio Júnior',
                'quantity' => (int) ($source['quantity'] ?? 1),
                'po_number' => $source['po_number'] ?? null,
                'reason_code' => (int) $source['reason_code'],
                'action_required' => $source['action_required'] ?? 'Repair',
                'special_comments' => $source['special_comments'] ?? $source['comments'] ?? null,
                'financial_comments' => $source['financial_comments'] ?? null,
                'item_returned' => $source['item_returned'] ?? 'No',
                'date_received' => $source['date_received'] ?? null,
                'credit_issued' => $source['credit_issued'] ?? 'No',
                'credit_amount' => $source['credit_amount'] ?? null,
                'credit_date_issued' => $source['credit_date_issued'] ?? null,
                'credit_issued_by' => $source['credit_issued_by'] ?? null,
                'transaction_number' => $source['transaction_number'] ?? null,
                'status' => 'issued',
                'version' => $newVersion,
                'parent_rma_id' => $parentRoot,
                'revision_reason' => $reason,
                'shipping_carrier' => $source['shipping_carrier'] ?? null,
                'tracking_number' => $source['tracking_number'] ?? null,
                'shipped_at' => $source['shipped_at'] ?? null,
                'evaluated_at' => $source['evaluated_at'] ?? null,
                'evaluation_notes' => $source['evaluation_notes'] ?? null,
            ]);

            if ($items === []) {
                $desc = trim((string) ($source['product_name'] ?? 'Item'));
                $extra = trim(($source['brand'] ?? '') . ' ' . ($source['model'] ?? ''));
                if ($extra !== '') {
                    $desc .= ' (' . $extra . ')';
                }
                $itemModel->create([
                    'rma_id' => $newId,
                    'line_number' => 1,
                    'quantity' => (int) ($source['quantity'] ?? 1),
                    'item_number' => $source['item_number'] ?? null,
                    'description' => $desc,
                    'po_number' => $source['po_number'] ?? null,
                    'serial_number' => $source['serial_number'] ?? null,
                    'reason_code' => (int) $source['reason_code'],
                    'action_required' => (string) ($source['action_required'] ?? 'Repair'),
                ]);
            } else {
                foreach ($items as $i => $item) {
                    $itemModel->create([
                        'rma_id' => $newId,
                        'line_number' => $i + 1,
                        'quantity' => (int) $item['quantity'],
                        'item_number' => $item['item_number'] ?? null,
                        'description' => (string) $item['description'],
                        'po_number' => $item['po_number'] ?? null,
                        'serial_number' => $item['serial_number'] ?? null,
                        'reason_code' => (int) $item['reason_code'],
                        'action_required' => (string) $item['action_required'],
                        'replacement_serial_number' => $item['replacement_serial_number'] ?? null,
                    ]);
                }
            }

            (new TicketEvent($this->db))->record(
                (int) $source['ticket_id'],
                'rma_revised',
                'RMA ' . $source['rma_number'] . ' revised to v' . $newVersion,
                'agent',
                (string) ($authUser['name'] ?? 'agent'),
                Visibility::PRIVATE_INTERNAL,
                ['source_rma_id' => $sourceId, 'new_rma_id' => $newId, 'reason' => $reason]
            );

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            flash_set('errors', ['rma.error.save' => true]);
            redirect('/?route=rma/print&id=' . $sourceId);
        }

        flash_set('admin_success', 'rma_revised');
        redirect('/?route=rma/print&id=' . $newId);
    }

    public function updateLifecycle(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $id = (int) ($_POST['rma_id'] ?? 0);
        $rmaModel = new Rma($this->db);
        $rma = $id > 0 ? $rmaModel->findById($id) : null;
        if ($rma === null) {
            flash_set('errors', ['rma.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $fields = [
            'status' => trim((string) ($_POST['status'] ?? '')),
            'shipping_carrier' => trim((string) ($_POST['shipping_carrier'] ?? '')),
            'tracking_number' => trim((string) ($_POST['tracking_number'] ?? '')),
            'declared_value' => trim((string) ($_POST['declared_value'] ?? '')),
            'freight_payer' => trim((string) ($_POST['freight_payer'] ?? '')),
            'customs_notes' => trim((string) ($_POST['customs_notes'] ?? '')),
            'shipped_at' => trim((string) ($_POST['shipped_at'] ?? '')),
        ];
        if ($this->canManageFinance($authUser)) {
            $fields['item_returned'] = trim((string) ($_POST['item_returned'] ?? ''));
            $fields['date_received'] = trim((string) ($_POST['date_received'] ?? ''));
            $fields['credit_issued'] = trim((string) ($_POST['credit_issued'] ?? ''));
            $fields['credit_amount'] = trim((string) ($_POST['credit_amount'] ?? ''));
            $fields['credit_date_issued'] = trim((string) ($_POST['credit_date_issued'] ?? ''));
            $fields['credit_issued_by'] = trim((string) ($_POST['credit_issued_by'] ?? ''));
            $fields['transaction_number'] = trim((string) ($_POST['transaction_number'] ?? ''));
            $fields['financial_comments'] = trim((string) ($_POST['financial_comments'] ?? ''));
        }

        // Drop empty keys so we don't null everything accidentally when only some fields posted
        $fields = array_filter($fields, static fn($v) => $v !== '');

        try {
            $rmaModel->updateLifecycle($id, $fields);

            $itemModel = new RmaItem($this->db);
            $replacementMap = $_POST['replacement_serial'] ?? [];
            if (is_array($replacementMap)) {
                foreach ($replacementMap as $itemId => $serial) {
                    $itemModel->updateReplacementSerial((int) $itemId, (string) $serial);
                }
            }

            (new TicketEvent($this->db))->record(
                (int) $rma['ticket_id'],
                'rma_lifecycle',
                'RMA ' . $rma['rma_number'] . ' updated (' . ($fields['status'] ?? 'fields') . ')',
                'agent',
                (string) ($authUser['name'] ?? 'agent'),
                Visibility::PRIVATE_INTERNAL,
                $fields
            );

            domain_event('rma.status_changed', [
                'rma_id' => $id,
                'ticket_id' => (int) $rma['ticket_id'],
                'rma_number' => (string) ($rma['rma_number'] ?? ''),
                'fields' => $fields,
            ]);

            // Never auto-close the ticket from RMA lifecycle updates
            flash_set('admin_success', 'rma_lifecycle');
        } catch (Throwable $e) {
            flash_set('errors', ['rma.error.save' => true]);
        }

        redirect('/?route=rma/print&id=' . $id);
    }

    public function print(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_FINANCE]);
        $id = (int) ($_GET['id'] ?? 0);
        $rmaModel = new Rma($this->db);
        $rma = $id > 0 ? $rmaModel->findById($id) : null;

        if ($rma === null) {
            flash_set('errors', ['rma.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $items = (new RmaItem($this->db))->listByRma($id);
        $versions = $rmaModel->listVersions($id);
        $reasonCodes = Rma::REASON_CODES;
        $statuses = Rma::STATUSES;
        $company = $this->config['company'] ?? [];
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);
        $pageTitle = 'RMA ' . ($rma['rma_number'] ?? '') . ' | Prime Life Science';
        $currentPath = 'admin';
        $config = $this->config;
        $printMode = true;
        $previewMode = false;
        $canEditFinance = $this->canManageFinance($authUser);

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/print_rma.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $ticket
     * @return list<array<string, mixed>>
     */
    private function parseItems(array $post, array $ticket): array
    {
        $quantities = $post['item_quantity'] ?? null;
        $items = [];

        if (is_array($quantities) && $quantities !== []) {
            $count = count($quantities);
            for ($i = 0; $i < $count; $i++) {
                $desc = trim((string) ($post['item_description'][$i] ?? ''));
                $reason = (int) ($post['item_reason_code'][$i] ?? 0);
                $action = trim((string) ($post['item_action'][$i] ?? ''));
                $qty = max(1, (int) ($quantities[$i] ?? 1));
                if ($desc === '' && $reason === 0) {
                    continue;
                }
                $items[] = [
                    'quantity' => $qty,
                    'item_number' => trim((string) ($post['item_number'][$i] ?? '')),
                    'description' => $desc !== '' ? $desc : (string) ($ticket['product_name'] ?? 'Item'),
                    'po_number' => trim((string) ($post['item_po_number'][$i] ?? '')),
                    'serial_number' => trim((string) ($post['item_serial_number'][$i] ?? '')),
                    'reason_code' => $reason,
                    'action_required' => $action,
                    'replacement_serial_number' => trim((string) ($post['item_replacement_serial'][$i] ?? '')),
                ];
            }
        }

        if ($items === []) {
            // Legacy single-item fallback from header fields
            $desc = trim((string) ($ticket['product_name'] ?? 'Item'));
            $extra = trim(($ticket['brand'] ?? '') . ' ' . ($ticket['model'] ?? ''));
            if ($extra !== '') {
                $desc .= ' (' . $extra . ')';
            }
            $items[] = [
                'quantity' => max(1, (int) ($post['quantity'] ?? 1)),
                'item_number' => (string) ($ticket['item_number'] ?? ''),
                'description' => $desc,
                'po_number' => trim((string) ($post['po_number'] ?? '')),
                'serial_number' => (string) ($ticket['serial_number'] ?? ''),
                'reason_code' => (int) ($post['reason_code'] ?? 0),
                'action_required' => trim((string) ($post['action_required'] ?? '')),
                'replacement_serial_number' => '',
            ];
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $snapshot
     * @param list<array<string, mixed>> $items
     * @return array<string, bool>
     */
    private function validateIssue(array $data, array $snapshot, array $items): array
    {
        $errors = [];
        if (trim((string) ($snapshot['company_name'] ?? '')) === '') {
            $errors['rma.error.company'] = true;
        }
        if ($data['processed_by'] === '') {
            $errors['rma.error.processed_by'] = true;
        }
        if ($items === []) {
            $errors['rma.error.items'] = true;
        }
        foreach ($items as $item) {
            if (!isset(Rma::REASON_CODES[(int) $item['reason_code']])) {
                $errors['rma.error.reason'] = true;
            }
            if (!in_array($item['action_required'], Rma::ACTIONS, true)) {
                $errors['rma.error.action'] = true;
            }
            if ($item['action_required'] === 'Replace' && trim((string) ($item['replacement_serial_number'] ?? '')) === '') {
                $errors['rma.error.replacement_required'] = true;
            }
            if (trim((string) $item['description']) === '') {
                $errors['rma.error.items'] = true;
            }
        }
        if (!empty($data['return_address_override'])) {
            if (trim((string) ($data['return_address_override_reason'] ?? '')) === '') {
                $errors['rma.error.return_address_reason'] = true;
            }
        }
        return $errors;
    }

    /**
     * @param array<string, mixed> $post
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>|null $organization
     * @param array<string, mixed> $snapshot
     * @return array<string, mixed>
     */
    private function buildIssueData(array $post, int $ticketId, ?array $organization, array $snapshot, array $items): array
    {
        $company = $this->config['company'] ?? [];
        $returnDefault = [
            'line1' => (string) ($company['address'] ?? ''),
            'attention' => (string) ($company['attention'] ?? ''),
            'phone' => (string) ($company['phone'] ?? ''),
        ];
        $override = !empty($post['use_alternate_return_address']);
        $overrideAddress = [
            'line1' => trim((string) ($post['alternate_return_address_line1'] ?? '')),
            'attention' => trim((string) ($post['alternate_return_attention'] ?? '')),
            'phone' => trim((string) ($post['alternate_return_phone'] ?? '')),
        ];
        if ($override) {
            $snapshot['return_address'] = $overrideAddress;
            $snapshot['return_address_reason'] = trim((string) ($post['alternate_return_reason'] ?? ''));
        } else {
            $snapshot['return_address'] = $returnDefault;
        }
        $snapshot['shipping'] = [
            'declared_value' => trim((string) ($post['declared_value'] ?? '')),
            'freight_payer' => trim((string) ($post['freight_payer'] ?? '')),
            'customs_notes' => trim((string) ($post['customs_notes'] ?? '')),
        ];
        return [
            'ticket_id' => $ticketId,
            'company_organization_id' => $organization['id'] ?? null,
            'snapshot' => $snapshot,
            'rma_number_preview' => (new Rma($this->db))->generateNumber(),
            'date_issued' => gmdate('Y-m-d'),
            'processed_by' => trim((string) ($post['processed_by'] ?? ($company['rma_processed_by'] ?? ''))),
            'attention_to' => trim((string) ($post['attention_to'] ?? ($company['attention'] ?? ''))),
            'special_comments' => trim((string) ($post['special_comments'] ?? '')),
            'financial_comments' => '',
            'item_returned' => 'No',
            'date_received' => '',
            'credit_issued' => 'No',
            'credit_amount' => '',
            'credit_date_issued' => '',
            'credit_issued_by' => '',
            'transaction_number' => '',
            'status' => 'issued',
            'version' => 1,
            'return_address_override' => $override ? $overrideAddress : null,
            'return_address_override_reason' => $override ? trim((string) ($post['alternate_return_reason'] ?? '')) : null,
            'declared_value' => trim((string) ($post['declared_value'] ?? '')),
            'freight_payer' => trim((string) ($post['freight_payer'] ?? '')),
            'customs_notes' => trim((string) ($post['customs_notes'] ?? '')),
            'shipping_carrier' => '',
            'tracking_number' => '',
            'items' => $items,
        ];
    }

    /**
     * @param array<string, mixed> $user
     */
    private function canManageFinance(array $user): bool
    {
        return StaffAccess::seesFinance($this->db, $user);
    }
}
