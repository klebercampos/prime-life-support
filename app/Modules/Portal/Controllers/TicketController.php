<?php

declare(strict_types=1);

namespace App\Modules\Portal\Controllers;

use App\Helpers\FileStorage;
use App\Helpers\Mailer;
use App\Helpers\TicketOrganizationSync;
use App\Helpers\Visibility;
use App\Models\AccessToken;
use App\Models\Customer;
use App\Models\Organization;
use App\Modules\Equipment\Services\EquipmentService;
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
        $pageTitle = 'Abrir Chamado | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'ticket/create';
        $config = $this->config;
        $errors = flash_get('errors', []);
        $old = flash_get('old', []);
        $origins = EquipmentService::PURCHASE_ORIGINS;
        $distributors = (new Organization($this->db))->list(Organization::TYPE_DISTRIBUTOR, true);

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/create_ticket.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function store(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=ticket/create');
        }

        $data = $this->normalizeTicketInput($_POST);
        $errors = $this->validateTicketInput($data);

        $files = $this->normalizeUploadedFiles($_FILES['attachments'] ?? null);
        if ($files !== []) {
            $fileErrors = $this->validateUploads($files);
            $errors = array_merge($errors, $fileErrors);
        }

        if ($errors !== []) {
            flash_set('errors', $errors);
            flash_set('old', $data);
            redirect('/?route=ticket/create');
        }

        $customerModel = new Customer($this->db);
        $equipment = new EquipmentService($this->db);
        $ticketModel = new Ticket($this->db);
        $eventModel = new TicketEvent($this->db);
        $tokenModel = new AccessToken($this->db);

        $protocol = '';
        $ticketId = 0;
        $customerInvitePlain = null;

        try {
            $this->db->beginTransaction();

            $customerId = $customerModel->create([
                'company_name' => $data['company_name'],
                'account_number' => $data['account_number'],
                'contact_person' => $data['contact_person'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'city' => $data['city'],
                'state' => $data['state'],
                'zip_code' => $data['zip_code'],
                'fax' => $data['fax'],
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
            ]);

            $protocol = $ticketModel->generateProtocol();
            $ticketId = $ticketModel->create([
                'protocol' => $protocol,
                'customer_id' => $customerId,
                'product_id' => $productId,
                'issue_description' => $data['issue_description'],
                'status' => 'Aberto',
                'is_notified' => false,
                'opened_by_channel' => $data['opened_by_channel'],
            ]);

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

            $inviteTtl = (int) ($this->config['security']['invite_ttl'] ?? 2_592_000); // 30 days
            $customerInvite = $tokenModel->create(
                AccessToken::PURPOSE_INVITE,
                $ticketId,
                null,
                $data['email'],
                null,
                $inviteTtl,
                'end_customer'
            );
            $customerInvitePlain = $customerInvite['plain'];

            $eventModel->record(
                $ticketId,
                'invite_created',
                'Access invite created for ' . $data['email'],
                'system',
                'system',
                Visibility::PRIVATE_INTERNAL,
                ['email' => $data['email'], 'viewer_role' => 'end_customer']
            );

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            flash_set('errors', ['client.error.save' => true]);
            flash_set('old', $data);
            redirect('/?route=ticket/create');
        }

        $ticket = $ticketModel->findById($ticketId) ?? [
            'id' => $ticketId,
            'protocol' => $protocol,
            'company_name' => $data['company_name'],
            'contact_person' => $data['contact_person'],
            'email' => $data['email'],
            'product_name' => $data['product_name'],
            'issue_description' => $data['issue_description'],
            'status' => 'Aberto',
            'opened_by_channel' => $data['opened_by_channel'],
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $locale = $this->detectLocale();
        $notified = domain_event('ticket.created', [
            'ticket' => $ticket,
            'invite_token' => is_string($customerInvitePlain) ? $customerInvitePlain : null,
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
            'access_token' => $customerInvitePlain,
            'internal_notified' => (int) ($notifyResult['internal_count'] ?? 0),
        ]);

        redirect('/?route=ticket/receipt&protocol=' . urlencode($protocol));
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
        $pageTitle = 'Acompanhar Chamado | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'ticket/track';
        $config = $this->config;
        $errors = flash_get('errors', []);
        $old = flash_get('old', []);
        $ticket = null;
        $messages = [];
        $attachments = [];
        $events = [];
        $viewer = 'end_customer';
        $accessTokenPlain = trim((string) ($_GET['token'] ?? ($old['token'] ?? '')));

        $protocol = trim((string) ($_GET['protocol'] ?? ($old['protocol'] ?? '')));
        $email = trim((string) ($_GET['email'] ?? ($old['email'] ?? '')));

        $ticketModel = new Ticket($this->db);
        $eventModel = new TicketEvent($this->db);
        $tokenModel = new AccessToken($this->db);

        if ($accessTokenPlain !== '') {
            header('Referrer-Policy: no-referrer');
            $tokenRow = $tokenModel->findValid($accessTokenPlain);
            if ($tokenRow === null || empty($tokenRow['ticket_id'])) {
                $errors['client.error.invite_invalid'] = true;
            } else {
                $ticket = $ticketModel->findById((int) $tokenRow['ticket_id']);
                if ($ticket === null) {
                    $errors['client.error.not_found'] = true;
                } else {
                    $viewer = (string) ($tokenRow['viewer_role'] ?? 'end_customer');
                    $ttl = (int) ($this->config['security']['ticket_access_ttl'] ?? 14400);
                    grant_ticket_access(
                        (int) $ticket['id'],
                        (string) ($tokenRow['email'] ?? ''),
                        $ttl,
                        $viewer
                    );
                    $tokenModel->markUsed((int) $tokenRow['id']);
                    // Drop token from the URL after exchanging for a session (keeps invite links working once).
                    if (empty($_GET['keep_token'])) {
                        redirect('/?route=ticket/track');
                    }
                    $allowed = Visibility::allowedForViewer($viewer);
                    $messages = $ticketModel->getMessages((int) $ticket['id'], false, $allowed);
                    $attachments = $ticketModel->getAttachments((int) $ticket['id'], $allowed);
                    $events = $eventModel->listByTicket((int) $ticket['id'], $allowed);
                }
            }
        } elseif ($protocol !== '' && $email !== '') {
            $ticket = $ticketModel->findByProtocolAndEmail($protocol, $email);
            if ($ticket === null) {
                $errors['client.error.not_found'] = true;
            } else {
                $viewer = 'end_customer';
                $ttl = (int) ($this->config['security']['ticket_access_ttl'] ?? 14400);
                grant_ticket_access((int) $ticket['id'], $email, $ttl, $viewer);
                $allowed = Visibility::allowedForViewer($viewer);
                $messages = $ticketModel->getMessages((int) $ticket['id'], false, $allowed);
                $attachments = $ticketModel->getAttachments((int) $ticket['id'], $allowed);
                $events = $eventModel->listByTicket((int) $ticket['id'], $allowed);
            }
        } elseif (!empty($_SESSION['ticket_access']) && is_array($_SESSION['ticket_access'])) {
            // Resume a valid participant session after invite token exchange.
            foreach ($_SESSION['ticket_access'] as $tid => $meta) {
                $tid = (int) $tid;
                $viewer = ticket_access_viewer($tid);
                if ($viewer === null) {
                    continue;
                }
                $ticket = $ticketModel->findById($tid);
                if ($ticket === null) {
                    continue;
                }
                $allowed = Visibility::allowedForViewer($viewer);
                $messages = $ticketModel->getMessages($tid, false, $allowed);
                $attachments = $ticketModel->getAttachments($tid, $allowed);
                $events = $eventModel->listByTicket($tid, $allowed);
                break;
            }
        }

        $flashMessage = flash_get('track_success');

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/track_ticket.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function lookup(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=ticket/track');
        }

        $protocol = strtoupper(trim((string) ($_POST['protocol'] ?? '')));
        $email = trim((string) ($_POST['email'] ?? ''));
        $token = trim((string) ($_POST['token'] ?? ''));

        if ($token !== '') {
            redirect('/?route=ticket/track&token=' . urlencode($token));
        }

        flash_set('old', ['protocol' => $protocol, 'email' => $email]);

        if ($protocol === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash_set('errors', ['client.error.track_required' => true]);
            redirect('/?route=ticket/track');
        }

        // Keep legacy lookup working; prefer token links for new invites.
        redirect('/?route=ticket/track&protocol=' . urlencode($protocol) . '&email=' . urlencode($email));
    }

    public function addMessage(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=ticket/track');
        }

        $protocol = strtoupper(trim((string) ($_POST['protocol'] ?? '')));
        $email = trim((string) ($_POST['email'] ?? ''));
        $token = trim((string) ($_POST['token'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));

        $ticketModel = new Ticket($this->db);
        $eventModel = new TicketEvent($this->db);
        $tokenModel = new AccessToken($this->db);
        $ticket = null;
        $viewer = 'end_customer';
        $redirectQs = '';
        $tokenRow = null;

        if ($token !== '') {
            $tokenRow = $tokenModel->findValid($token);
            if ($tokenRow !== null && !empty($tokenRow['ticket_id'])) {
                $ticket = $ticketModel->findById((int) $tokenRow['ticket_id']);
                $viewer = (string) ($tokenRow['viewer_role'] ?? 'end_customer');
                $redirectQs = 'token=' . urlencode($token);
            }
        }

        if ($ticket === null) {
            $ticket = $ticketModel->findByProtocolAndEmail($protocol, $email);
            $redirectQs = 'protocol=' . urlencode($protocol) . '&email=' . urlencode($email);
        }

        if ($ticket === null) {
            flash_set('errors', ['client.error.not_found' => true]);
            flash_set('old', ['protocol' => $protocol, 'email' => $email, 'token' => $token]);
            redirect('/?route=ticket/track');
        }

        $sessionViewer = ticket_access_viewer((int) $ticket['id']);
        if ($sessionViewer !== null) {
            $viewer = $sessionViewer;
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
            redirect('/?route=ticket/track&' . $redirectQs);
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
            redirect('/?route=ticket/track&' . $redirectQs);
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

        flash_set('track_success', true);
        redirect('/?route=ticket/track&' . $redirectQs);
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, string>
     */
    private function normalizeTicketInput(array $post): array
    {
        $fields = [
            'company_name', 'account_number', 'contact_person', 'email', 'phone',
            'address', 'city', 'state', 'zip_code', 'fax',
            'product_name', 'brand', 'model', 'item_number', 'serial_number',
            'purchase_date', 'purchase_origin', 'issue_description', 'opened_by_channel',
        ];

        $data = [];
        foreach ($fields as $field) {
            $data[$field] = trim((string) ($post[$field] ?? ''));
        }
        $data['email'] = strtolower($data['email']);
        if (!in_array($data['opened_by_channel'], ['end_customer', 'distributor', 'prime'], true)) {
            $data['opened_by_channel'] = 'end_customer';
        }

        return $data;
    }

    /**
     * @param array<string, string> $data
     * @return array<string, bool>
     */
    private function validateTicketInput(array $data): array
    {
        $errors = [];
        $required = [
            'company_name', 'contact_person', 'email', 'phone', 'address',
            'city', 'state', 'zip_code', 'product_name', 'brand', 'model',
            'serial_number', 'purchase_origin', 'issue_description',
        ];

        foreach ($required as $field) {
            if ($data[$field] === '') {
                $errors['client.error.required'] = true;
                break;
            }
        }

        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['client.error.email'] = true;
        }

        if ($data['purchase_origin'] !== '' && !in_array($data['purchase_origin'], EquipmentService::PURCHASE_ORIGINS, true)) {
            $errors['client.error.origin'] = true;
        }

        if ($data['purchase_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['purchase_date'])) {
            $errors['client.error.date'] = true;
        }

        if (mb_strlen($data['issue_description']) > 0 && mb_strlen($data['issue_description']) < 10) {
            $errors['client.error.issue_short'] = true;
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
