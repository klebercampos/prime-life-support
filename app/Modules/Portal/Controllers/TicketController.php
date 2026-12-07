<?php

declare(strict_types=1);

namespace App\Modules\Portal\Controllers;

use App\Core\RateLimiter;
use App\Helpers\Auth;
use App\Helpers\FileStorage;
use App\Helpers\TicketOrganizationSync;
use App\Helpers\Visibility;
use App\Models\Customer;
use App\Modules\Access\Services\StaffOpening;
use App\Modules\Access\Services\VerificationService;
use App\Modules\Equipment\Repositories\EquipmentRepository;
use App\Modules\Equipment\Services\EquipmentDuplicates;
use App\Modules\Equipment\Services\EquipmentPublic;
use App\Modules\Equipment\Services\EquipmentRegistry;
use App\Modules\Equipment\Services\EquipmentService;
use App\Modules\Equipment\Services\PublicCode;
use App\Modules\Equipment\Services\QrPrefill;
use App\Modules\Portal\Services\PortalForm;
use App\Modules\Portal\Services\PortalGuard;
use App\Modules\Tickets\Services\TicketEquipmentQuery;
use App\Modules\Tickets\Services\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketEvent;
use PDO;
use Throwable;

final class TicketController
{
    private const MAX_UPLOAD_BYTES = 5_242_880; // 5 MB
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
    private const ALLOWED_MIME = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'application/pdf',
    ];

    public function __construct(
        private readonly PDO $db,
        private readonly array $config
    ) {
    }

    public function create(): void
    {
        $armed = (new PortalGuard($this->db))->arm();
        $code = trim((string) ($_GET['e'] ?? ''));
        $prefill = null;
        $qrNotice = '';
        if ($code !== '' && PublicCode::isWellFormed($code) && (new QrPrefill($this->config))->enabled()) {
            $lookup = (new EquipmentPublic($this->db))->lookup($code);
            if (($lookup['ok'] ?? false) === true) {
                $prefill = $lookup;
                $prefill['equipment_code'] = $code;
            } else {
                $qrNotice = 'portal.qr.missing';
            }
        }

        $pageTitle = __('nav.new_ticket') . ' | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'ticket/create';
        $config = $this->config;
        $errors = flash_get('errors', []);
        $old = flash_get('old', []);
        if (!is_array($errors)) {
            $errors = [];
        }
        if (!is_array($old)) {
            $old = [];
        }
        $origins = EquipmentService::PURCHASE_ORIGINS;
        $token = $armed['token'];
        $focus = (string) flash_get('portal_focus', '');
        $openStep = $this->openStep($focus);
        $askDuplicate = isset($errors['portal.duplicate.question']);

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/create_ticket.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function duplicate(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        $exists = false;
        if (csrf_verify($_POST['_csrf'] ?? null)) {
            $key = 'portal:duplicate:' . hash('sha256', client_ip());
            $hit = (new RateLimiter($this->db))->hit($key, 60, 3600);
            if (!$hit['limited']) {
                $exists = $this->equipmentHasOpenTicket(
                    trim((string) ($_POST['equipment_code'] ?? '')),
                    trim((string) ($_POST['serial_number'] ?? ''))
                );
            }
        }
        echo json_encode(['exists' => $exists]);
        exit;
    }

    public function store(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            $this->ticketFormRedirect();
        }

        $guard = new PortalGuard($this->db);
        $spam = $guard->inspect($_POST);
        if ($spam === 'replay' || $spam === 'honeypot') {
            $this->toVerify(trim((string) ($_POST['email'] ?? '')));
        }
        if ($spam !== null) {
            flash_set('errors', [$spam => true]);
            flash_set('old', $this->normalizeTicketInput($_POST));
            $this->ticketFormRedirect();
        }

        $data = $this->normalizeTicketInput($_POST);
        $equipmentCode = trim((string) ($_POST['equipment_code'] ?? ''));
        $trustedLookup = null;
        if ($equipmentCode !== '' && PublicCode::isWellFormed($equipmentCode) && (new QrPrefill($this->config))->enabled()) {
            $lookup = (new EquipmentPublic($this->db))->lookup($equipmentCode);
            if ($lookup['ok'] === true) {
                $trustedLookup = $lookup;
                foreach (['product_name', 'brand', 'model', 'item_number', 'serial_number'] as $field) {
                    if ($data[$field] === '' && ($lookup[$field] ?? '') !== '') {
                        $data[$field] = (string) $lookup[$field];
                    }
                }
            }
        }
        $serialOptional = $trustedLookup !== null && $data['serial_number'] === '';
        $errors = $this->validateTicketInput($data, $serialOptional);

        $files = $this->normalizeUploadedFiles($_FILES['attachments'] ?? null);
        if ($files !== []) {
            $fileErrors = $this->validateUploads($files);
            $errors = array_merge($errors, $fileErrors);
        }

        if ($errors !== []) {
            flash_set('errors', $errors);
            flash_set('old', $data);
            flash_set('portal_focus', $this->firstInvalidField($data, $errors));
            $this->ticketFormRedirect();
        }

        $guard->consume((string) ($_POST['portal_token'] ?? ''));

        $customerModel = new Customer($this->db);
        $equipment = new EquipmentService($this->db);
        $ticketModel = new Ticket($this->db);
        $eventModel = new TicketEvent($this->db);

        $protocol = '';
        $ticketId = 0;
        $auth = new Auth($this->db, $this->config);
        $staffUser = $auth->user();
        $isStaff = is_array($staffUser)
            && in_array((string) ($staffUser['role'] ?? ''), [Auth::ROLE_ADMIN, Auth::ROLE_AGENT], true);
        if (!$isStaff && $data['opened_by_channel'] === 'prime') {
            $data['opened_by_channel'] = 'end_customer';
        }

        try {
            $this->db->beginTransaction();

            $resolved = (new EquipmentRegistry($this->db))->forNewTicket($equipmentCode, $data);
            if ($equipmentCode !== '' && $resolved['id'] > 0) {
                $open = (new EquipmentDuplicates($this->db))->hasOpenTicket($resolved['id']);
                if ($open['exists'] && (string) ($_POST['confirm_duplicate'] ?? '') !== '1') {
                    $this->db->rollBack();
                    flash_set('errors', ['portal.duplicate.question' => true]);
                    flash_set('old', $data);
                    flash_set('portal_focus', 'serial_number');
                    $this->ticketFormRedirect();
                }
            }

            $customerId = $customerModel->create([
                'company_name' => $data['company_name'],
                'account_number' => '',
                'contact_person' => $data['contact_person'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'address' => '',
                'city' => '',
                'state' => '',
                'zip_code' => '',
                'fax' => '',
            ]);

            $productId = $equipment->create([
                'customer_id' => $customerId,
                'product_name' => $data['product_name'],
                'brand' => $data['brand'],
                'model' => $data['model'],
                'item_number' => $data['item_number'],
                'serial_number' => $data['serial_number'],
                'purchase_date' => $data['purchase_date'],
                'purchase_origin' => $data['purchase_origin'],
                'equipment_id' => $resolved['id'],
            ]);

            $protocol = $ticketModel->generateProtocol();
            $ticketId = $ticketModel->create([
                'protocol' => $protocol,
                'customer_id' => $customerId,
                'product_id' => $productId,
                'issue_description' => $data['issue_description'],
                'status' => $isStaff ? TicketStatus::OPEN : TicketStatus::UNVERIFIED,
                'is_notified' => false,
                'opened_by_channel' => $data['opened_by_channel'],
                'equipment_id' => $resolved['id'],
            ]);
            (new TicketEquipmentQuery($this->db))->markDuplicate($ticketId, $resolved['id']);
            $this->rememberTriage($ticketId, $data['category'], $data['urgency']);

            $ticketModel->addMessage(
                $ticketId,
                'CLIENT',
                $data['contact_person'],
                $data['issue_description'],
                false,
                Visibility::ALL_PARTICIPANTS
            );

            $this->storeAttachments($ticketModel, $ticketId, $files, Visibility::ALL_PARTICIPANTS);

            (new TicketOrganizationSync($this->db))->syncNewTicket(
                $ticketId,
                $customerId,
                $data,
                $data['purchase_origin'],
                $data['opened_by_channel']
            );

            $eventModel->record(
                $ticketId,
                'opened',
                'Ticket opened via ' . $data['opened_by_channel'] . ' — ' . $protocol,
                'client',
                $data['contact_person'],
                Visibility::ALL_PARTICIPANTS,
                ['opened_by_channel' => $data['opened_by_channel'], 'purchase_origin' => $data['purchase_origin']]
            );

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            flash_set('errors', ['client.error.save' => true]);
            flash_set('old', $data);
            $this->ticketFormRedirect();
        }

        $ticket = $ticketModel->findById($ticketId) ?? [
            'id' => $ticketId,
            'protocol' => $protocol,
            'company_name' => $data['company_name'],
            'contact_person' => $data['contact_person'],
            'email' => $data['email'],
            'product_name' => $data['product_name'],
            'issue_description' => $data['issue_description'],
            'status' => $isStaff ? 'Aberto' : 'Aberto',
            'status_code' => $isStaff ? TicketStatus::OPEN : TicketStatus::UNVERIFIED,
            'opened_by_channel' => $data['opened_by_channel'],
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $locale = $this->detectLocale();
        $colleagues = $this->parseEmails((string) ($_POST['also_notify'] ?? ''));

        if ($isStaff) {
            (new StaffOpening($this->db))->complete(
                $ticket,
                $data['email'],
                $data['contact_person'],
                $colleagues,
                $locale
            );
            $notified = domain_event('ticket.created', [
                'ticket' => $ticket,
                'locale' => $locale,
            ]);
            $notifyResult = is_array($notified[0] ?? null) ? $notified[0] : [];
            $mailMode = 'queued';
            if (!empty($notifyResult['confirmation']['processed'])) {
                $mailMode = 'queued_sent';
            } elseif (($notifyResult['confirmation']['ok'] ?? false) === true) {
                $mailMode = 'queued';
            } elseif (($this->config['mail']['host'] ?? '') === '') {
                $mailMode = 'local_log';
            }
            flash_set('success_ticket', [
                'protocol' => $protocol,
                'email' => $data['email'],
                'mail_mode' => $mailMode,
                'internal_notified' => (int) ($notifyResult['internal_count'] ?? 0),
            ]);
            redirect('/?route=ticket/receipt&protocol=' . urlencode($protocol));
        }

        (new VerificationService($this->db))->begin(
            $ticketId,
            $data['email'],
            $data['contact_person'],
            $colleagues,
            $locale
        );
        $this->toVerify($data['email']);
    }

    public function receipt(): void
    {
        $protocol = trim((string) ($_GET['protocol'] ?? ''));
        $success = flash_get('success_ticket');
        $ticketModel = new Ticket($this->db);
        $ticket = $protocol !== '' ? $ticketModel->findByProtocol($protocol) : null;

        if ($ticket === null && is_array($success) && !empty($success['protocol'])) {
            $ticket = $ticketModel->findByProtocol((string) $success['protocol']);
        }

        $pageTitle = 'Protocolo | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'ticket/create';
        $config = $this->config;
        $mailMode = is_array($success) ? ($success['mail_mode'] ?? null) : null;
        $accessToken = is_array($success) ? ($success['access_token'] ?? null) : null;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/ticket_receipt.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function track(): void
    {
        $token = trim((string) ($_GET['token'] ?? ''));
        if ($token !== '') {
            header('Referrer-Policy: no-referrer');
            $result = (new TokenExchange($this->db))->redeem($token);
            if (empty($result['ok'])) {
                flash_set('errors', ['access.error.link_invalid' => true]);
                redirect('/?route=access/link');
            }
            $id = (int) ($result['ticket_id'] ?? 0);
            redirect($id > 0 ? '/?route=access/ticket&id=' . $id : '/?route=access/tickets');
        }

        $pageTitle = __('access.link.title') . ' | ' . ($this->config['app']['name'] ?? '');
        $currentPath = 'ticket/track';
        $config = $this->config;
        $errors = flash_get('errors', []);
        $notice = flash_get('access_notice');
        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/Access/Views/link.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function lookup(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['access.error.csrf' => true]);
            redirect('/?route=ticket/track');
        }

        $protocol = strtoupper(trim((string) ($_POST['protocol'] ?? '')));
        $email = trim((string) ($_POST['email'] ?? ''));
        $token = trim((string) ($_POST['token'] ?? ''));

        if ($token !== '') {
            header('Referrer-Policy: no-referrer');
            redirect('/?route=access/enter&token=' . urlencode($token));
        }

        (new MagicLinkService($this->db))->request($email, $protocol !== '' ? $protocol : null, client_ip());
        flash_set('access_notice', 'access.magic.sent');
        redirect('/?route=ticket/track');
    }

    public function addMessage(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=ticket/track');
        }

        $message = trim((string) ($_POST['message'] ?? ''));
        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $email = (new ParticipantGate($this->db))->email() ?? '';
        $gate = new ParticipantAccess($this->db);
        if ($email === '' || !$gate->canOpen($ticketId, $email)) {
            flash_set('errors', ['access.error.unavailable' => true]);
            redirect('/?route=access/link');
        }

        $ticketModel = new Ticket($this->db);
        $eventModel = new TicketEvent($this->db);
        $ticket = $ticketModel->findById($ticketId);
        $viewer = 'end_customer';
        $redirectQs = 'id=' . $ticketId;
        $tokenRow = null;

        if ($ticket === null) {
            flash_set('errors', ['access.error.unavailable' => true]);
            redirect('/?route=access/tickets');
        }

        $errors = [];
        if ($message === '' || mb_strlen($message) < 3) {
            $errors['client.error.message_required'] = true;
        }

        $files = $this->normalizeUploadedFiles($_FILES['attachments'] ?? null);
        if ($files !== []) {
            $errors = array_merge($errors, $this->validateUploads($files));
        }

        if ($errors !== []) {
            flash_set('errors', $errors);
            redirect('/?route=access/ticket&' . $redirectQs);
        }

        $visibility = $viewer === 'distributor' ? Visibility::DISTRIBUTOR : Visibility::ALL_PARTICIPANTS;
        // End-customer and distributor public replies stay on ALL_PARTICIPANTS by default
        if ($viewer === 'end_customer') {
            $visibility = Visibility::ALL_PARTICIPANTS;
        }

        $messageId = 0;
        $attachmentIds = [];
        try {
            $this->db->beginTransaction();
            $messageId = $ticketModel->addMessage(
                (int) $ticket['id'],
                'CLIENT',
                (string) ($ticket['contact_person'] ?: 'Participant'),
                $message,
                false,
                $visibility
            );
            $attachmentIds = $this->storeAttachments($ticketModel, (int) $ticket['id'], $files, $visibility);
            $eventModel->record(
                (int) $ticket['id'],
                'message',
                'Participant message (' . $viewer . ')',
                'client',
                (string) ($ticket['contact_person'] ?: 'Participant'),
                $visibility
            );
            $stmt = $this->db->prepare('UPDATE tickets SET is_notified = 0, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $stmt->execute(['id' => (int) $ticket['id']]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            flash_set('errors', ['client.error.save' => true]);
            redirect('/?route=access/ticket&' . $redirectQs);
        }

        $locale = $this->detectLocale();
        $actorEmail = strtolower(trim((string) ($ticket['email'] ?? '')));
        if (is_array($tokenRow) && !empty($tokenRow['email'])) {
            $actorEmail = strtolower(trim((string) $tokenRow['email']));
        } elseif ($email !== '') {
            $actorEmail = strtolower(trim($email));
        }

        $fresh = $ticketModel->findById((int) $ticket['id']) ?? $ticket;
        domain_event('message.created', [
            'ticket' => $fresh,
            'message' => $message,
            'visibility' => $visibility,
            'locale' => $locale,
            'actor_email' => $actorEmail,
            'message_id' => $messageId,
        ]);

        foreach ($attachmentIds as $att) {
            domain_event('attachment.added', [
                'ticket' => $fresh,
                'file_name' => (string) ($att['file_name'] ?? 'file'),
                'visibility' => (string) ($att['visibility'] ?? $visibility),
                'locale' => $locale,
                'actor_email' => $actorEmail,
                'attachment_id' => (int) ($att['id'] ?? 0),
            ]);
        }

        flash_set('access_notice', 'access.ticket.sent');
        redirect('/?route=access/ticket&' . $redirectQs);
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, string>
     */
    private function normalizeTicketInput(array $post): array
    {
        $fields = [
            'company_name', 'contact_person', 'email', 'phone', 'phone_country', 'phone_national',
            'product_name', 'brand', 'model', 'item_number', 'serial_number',
            'purchase_date', 'purchase_origin', 'issue_description', 'opened_by_channel',
            'category', 'urgency', 'also_notify', 'equipment_code',
        ];

        $data = [];
        foreach ($fields as $field) {
            $data[$field] = trim((string) ($post[$field] ?? ''));
        }
        foreach (['account_number', 'address', 'city', 'state', 'zip_code', 'fax'] as $blank) {
            $data[$blank] = '';
        }
        $data['email'] = strtolower($data['email']);
        $data['privacy_ok'] = (string) ($post['privacy_ok'] ?? '') === '1' ? '1' : '';
        $data['confirm_duplicate'] = (string) ($post['confirm_duplicate'] ?? '') === '1' ? '1' : '';
        if (!in_array($data['opened_by_channel'], array_merge(PortalForm::CHANNELS, ['prime']), true)) {
            $data['opened_by_channel'] = 'end_customer';
        }
        if ($data['phone_national'] !== '' && in_array($data['phone_country'], PortalForm::COUNTRIES, true)) {
            $digits = preg_replace('/\D+/', '', $data['phone_national']) ?? '';
            $data['phone'] = $digits === '' ? '' : $data['phone_country'] . ' ' . $digits;
        }

        return $data;
    }

    private function toVerify(string $email): never
    {
        $_SESSION['portal_verify_email'] = strtolower(trim($email));
        flash_set('portal_notice', 'portal.verify.sent');
        redirect('/?route=access/verify');
    }

    private function openStep(string $focus): int
    {
        if (in_array($focus, ['category', 'urgency', 'issue_description', 'privacy_ok', 'also_notify'], true)) {
            return 3;
        }
        if (in_array($focus, ['product_name', 'brand', 'model', 'item_number', 'serial_number', 'purchase_date', 'purchase_origin'], true)) {
            return 2;
        }

        return 1;
    }

    /**
     * @param array<string, string> $data
     * @param array<string, bool> $errors
     */
    private function firstInvalidField(array $data, array $errors): string
    {
        $order = [
            'portal.error.channel' => 'opened_by_channel',
            'portal.error.required' => '',
            'portal.error.email' => 'email',
            'portal.error.phone' => 'phone_national',
            'portal.error.category' => 'category',
            'portal.error.urgency' => 'urgency',
            'portal.error.issue' => 'issue_description',
            'portal.error.origin' => 'purchase_origin',
            'portal.error.consent' => 'privacy_ok',
            'portal.error.colleague' => 'also_notify',
            'portal.error.colleagues_max' => 'also_notify',
        ];
        foreach ($order as $key => $field) {
            if (!isset($errors[$key])) {
                continue;
            }
            if ($field !== '') {
                return $field;
            }
        }
        foreach (['company_name', 'contact_person', 'email', 'phone', 'product_name', 'brand', 'model', 'serial_number', 'purchase_origin', 'category', 'urgency', 'issue_description'] as $field) {
            if (($data[$field] ?? '') === '') {
                return $field === 'phone' ? 'phone_national' : $field;
            }
        }

        return 'company_name';
    }

    private function colleagueError(string $raw): ?string
    {
        $parts = preg_split('/[\s,;]+/', $raw) ?: [];
        $count = 0;
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }
            $count++;
            if (!filter_var($part, FILTER_VALIDATE_EMAIL)) {
                return 'portal.error.colleague';
            }
        }
        if ($count > 10) {
            return 'portal.error.colleagues_max';
        }

        return null;
    }

    private function equipmentHasOpenTicket(string $code, string $serial): bool
    {
        $repo = new EquipmentRepository($this->db);
        $duplicates = new EquipmentDuplicates($this->db);
        if ($code !== '' && PublicCode::isWellFormed($code) && (new QrPrefill($this->config))->enabled()) {
            $row = $repo->findActiveByCode($code);
            if ($row !== null && $duplicates->hasOpenTicket((int) $row['id'])['exists']) {
                return true;
            }
        }
        if ($serial === '') {
            return false;
        }
        foreach ($repo->findBySerial($serial) as $row) {
            if ($duplicates->hasOpenTicket((int) $row['id'])['exists']) {
                return true;
            }
        }

        return false;
    }

    private function rememberTriage(int $ticketId, string $category, string $urgency): void
    {
        try {
            $stmt = $this->db->prepare('UPDATE tickets SET category = :category, urgency = :urgency WHERE id = :id');
            $stmt->execute([
                'category' => $category,
                'urgency' => $urgency,
                'id' => $ticketId,
            ]);
        } catch (Throwable) {
        }
    }

    private function ticketFormRedirect(): never
    {
        $code = trim((string) ($_POST['equipment_code'] ?? ''));
        if (PublicCode::isWellFormed($code)) {
            redirect('/?route=abrir&e=' . rawurlencode($code));
        }
        redirect('/?route=ticket/create');
    }

    /**
     * @param array<string, string> $data
     * @return array<string, bool>
     */
    private function validateTicketInput(array $data, bool $serialOptional = false): array
    {
        $errors = [];
        $required = [
            'company_name', 'contact_person', 'email', 'phone',
            'product_name', 'brand', 'model', 'serial_number',
            'purchase_origin', 'issue_description', 'category', 'urgency',
        ];
        if ($serialOptional) {
            $required = array_values(array_filter(
                $required,
                static fn (string $field): bool => $field !== 'serial_number'
            ));
        }

        foreach ($required as $field) {
            if ($data[$field] === '') {
                $errors['portal.error.required'] = true;
                break;
            }
        }

        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['portal.error.email'] = true;
        }
        $phoneDigits = preg_replace('/[^\d+]/', '', $data['phone']) ?? '';
        if (!preg_match('/^\+\d{8,16}$/', $phoneDigits)) {
            $errors['portal.error.phone'] = true;
        }
        if (!in_array($data['category'], PortalForm::CATEGORIES, true)) {
            $errors['portal.error.category'] = true;
        }
        if (!in_array($data['urgency'], PortalForm::URGENCIES, true)) {
            $errors['portal.error.urgency'] = true;
        }
        if (!in_array($data['opened_by_channel'], PortalForm::CHANNELS, true) && $data['opened_by_channel'] !== 'prime') {
            $errors['portal.error.channel'] = true;
        }
        if (($data['privacy_ok'] ?? '') !== '1') {
            $errors['portal.error.consent'] = true;
        }
        $colleagueError = $this->colleagueError((string) ($data['also_notify'] ?? ''));
        if ($colleagueError !== null) {
            $errors[$colleagueError] = true;
        }

        if ($data['purchase_origin'] !== '' && !in_array($data['purchase_origin'], EquipmentService::PURCHASE_ORIGINS, true)) {
            $errors['portal.error.origin'] = true;
        }

        if ($data['purchase_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['purchase_date'])) {
            $errors['client.error.date'] = true;
        }

        if (mb_strlen($data['issue_description']) > 0 && mb_strlen($data['issue_description']) < 10) {
            $errors['portal.error.issue'] = true;
        }

        return $errors;
    }

    /**
     * @param array<string, mixed>|null $filesField
     * @return list<array{name: string, type: string, tmp_name: string, error: int, size: int}>
     */
    private function normalizeUploadedFiles(?array $filesField): array
    {
        if ($filesField === null || !isset($filesField['name'])) {
            return [];
        }

        $result = [];
        if (is_array($filesField['name'])) {
            $count = count($filesField['name']);
            for ($i = 0; $i < $count; $i++) {
                if (($filesField['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $result[] = [
                    'name' => (string) $filesField['name'][$i],
                    'type' => (string) ($filesField['type'][$i] ?? ''),
                    'tmp_name' => (string) $filesField['tmp_name'][$i],
                    'error' => (int) $filesField['error'][$i],
                    'size' => (int) $filesField['size'][$i],
                ];
            }
        } else {
            if ((int) ($filesField['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                return [];
            }
            $result[] = [
                'name' => (string) $filesField['name'],
                'type' => (string) ($filesField['type'] ?? ''),
                'tmp_name' => (string) $filesField['tmp_name'],
                'error' => (int) $filesField['error'],
                'size' => (int) $filesField['size'],
            ];
        }

        return $result;
    }

    /**
     * @param list<array{name: string, type: string, tmp_name: string, error: int, size: int}> $files
     * @return array<string, bool>
     */
    private function validateUploads(array $files): array
    {
        $errors = [];
        if (count($files) > 5) {
            $errors['client.error.upload_limit'] = true;
            return $errors;
        }

        foreach ($files as $file) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors['client.error.upload'] = true;
                continue;
            }
            if ($file['size'] > self::MAX_UPLOAD_BYTES) {
                $errors['client.error.upload_size'] = true;
            }

            if ($this->isDangerousUploadName($file['name'])) {
                $errors['client.error.upload_type'] = true;
                continue;
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                $errors['client.error.upload_type'] = true;
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']) ?: $file['type'];
            if (!in_array($mime, self::ALLOWED_MIME, true)) {
                $errors['client.error.upload_type'] = true;
            }
        }

        return $errors;
    }

    private function isDangerousUploadName(string $name): bool
    {
        $name = strtolower(trim($name));
        if ($name === '' || str_contains($name, "\0")) {
            return true;
        }
        // Reject executable / script suffixes anywhere in the name.
        if (preg_match('/\.(php\d*|phtml|phar|cgi|exe|js|shtml)(\.|$)/i', $name) === 1) {
            return true;
        }
        // Reject double extensions (e.g. invoice.pdf.jpg, shell.php.jpg).
        $parts = explode('.', $name);
        if (count($parts) > 2) {
            return true;
        }
        return false;
    }

    /**
     * @param list<array{name: string, type: string, tmp_name: string, error: int, size: int}> $files
     * @return list<array{id: int, file_name: string, visibility: string}>
     */
    private function storeAttachments(
        Ticket $ticketModel,
        int $ticketId,
        array $files,
        string $visibility = Visibility::ALL_PARTICIPANTS
    ): array {
        if ($files === []) {
            return [];
        }

        $storage = new FileStorage((string) $this->config['app']['root_path']);
        $eventModel = new TicketEvent($this->db);
        $saved = [];

        foreach ($files as $file) {
            $isUploaded = is_uploaded_file($file['tmp_name']);
            $key = $storage->storeTicketFile($ticketId, $file['tmp_name'], $file['name'], $isUploaded);
            $abs = $storage->absolutePath($key);
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($abs) ?: $file['type'];

            $attachmentId = $ticketModel->addAttachment(
                $ticketId,
                $file['name'],
                'private/' . $key,
                $mime,
                $key,
                null,
                $visibility
            );
            $eventModel->record(
                $ticketId,
                'attachment',
                'Attachment uploaded: ' . $file['name'],
                'client',
                null,
                $visibility
            );
            $saved[] = [
                'id' => $attachmentId,
                'file_name' => $file['name'],
                'visibility' => $visibility,
            ];
        }

        return $saved;
    }

    private function mailer(): Mailer
    {
        return new Mailer(
            $this->config['mail'] ?? [],
            (string) $this->config['app']['root_path'],
            $this->config['company'] ?? []
        );
    }

    /**
     * @return list<string>
     */
    private function parseEmails(string $raw): array
    {
        $parts = preg_split('/[\s,;]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = strtolower(trim((string) $part));
            if ($part !== '' && filter_var($part, FILTER_VALIDATE_EMAIL)) {
                $out[$part] = $part;
            }
        }

        return array_values($out);
    }

    private function detectLocale(): string
    {
        $cookie = $_COOKIE['pls_lang'] ?? '';
        if ($cookie === 'en-US' || $cookie === 'pt-BR') {
            return $cookie;
        }

        return (string) ($this->config['app']['locale'] ?? 'pt-BR');
    }

    private function requestBaseUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $scheme = $https ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        return $scheme . '://' . $host;
    }
}
