<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Mailer;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Ticket;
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
        $origins = Product::PURCHASE_ORIGINS;

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/client/create_ticket.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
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
        $productModel = new Product($this->db);
        $ticketModel = new Ticket($this->db);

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

            $productId = $productModel->create([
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
            ]);

            $ticketModel->addMessage(
                $ticketId,
                'CLIENT',
                $data['contact_person'],
                $data['issue_description'],
                false
            );

            $this->storeAttachments($ticketModel, $ticketId, $files);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            flash_set('errors', ['client.error.save' => true]);
            flash_set('old', $data);
            redirect('/?route=ticket/create');
        }

        $ticket = $ticketModel->findById($ticketId);
        $mailer = new Mailer(
            $this->config['mail'] ?? [],
            (string) $this->config['app']['root_path'],
            $this->config['company'] ?? []
        );
        $locale = $this->detectLocale();
        $mailResult = $mailer->sendTicketConfirmation($ticket ?? [
            'protocol' => $protocol,
            'company_name' => $data['company_name'],
            'contact_person' => $data['contact_person'],
            'email' => $data['email'],
            'product_name' => $data['product_name'],
            'status' => 'Aberto',
        ], $locale);

        flash_set('success_ticket', [
            'protocol' => $protocol,
            'email' => $data['email'],
            'mail_mode' => $mailResult['mode'] ?? 'local_log',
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

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/client/ticket_receipt.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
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

        $protocol = trim((string) ($_GET['protocol'] ?? ($old['protocol'] ?? '')));
        $email = trim((string) ($_GET['email'] ?? ($old['email'] ?? '')));

        if ($protocol !== '' && $email !== '') {
            $ticketModel = new Ticket($this->db);
            $ticket = $ticketModel->findByProtocolAndEmail($protocol, $email);
            if ($ticket === null) {
                $errors['client.error.not_found'] = true;
            } else {
                $messages = $ticketModel->getMessages((int) $ticket['id'], false);
                $attachments = $ticketModel->getAttachments((int) $ticket['id']);
            }
        }

        $flashMessage = flash_get('track_success');

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/client/track_ticket.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
    }

    public function lookup(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=ticket/track');
        }

        $protocol = strtoupper(trim((string) ($_POST['protocol'] ?? '')));
        $email = trim((string) ($_POST['email'] ?? ''));

        flash_set('old', ['protocol' => $protocol, 'email' => $email]);

        if ($protocol === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash_set('errors', ['client.error.track_required' => true]);
            redirect('/?route=ticket/track');
        }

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
        $message = trim((string) ($_POST['message'] ?? ''));

        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findByProtocolAndEmail($protocol, $email);

        if ($ticket === null) {
            flash_set('errors', ['client.error.not_found' => true]);
            flash_set('old', ['protocol' => $protocol, 'email' => $email]);
            redirect('/?route=ticket/track');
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
            redirect('/?route=ticket/track&protocol=' . urlencode($protocol) . '&email=' . urlencode($email));
        }

        try {
            $this->db->beginTransaction();
            $ticketModel->addMessage(
                (int) $ticket['id'],
                'CLIENT',
                (string) $ticket['contact_person'],
                $message,
                false
            );
            $this->storeAttachments($ticketModel, (int) $ticket['id'], $files);
            // New client activity should alert agents again
            $stmt = $this->db->prepare('UPDATE tickets SET is_notified = 0, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $stmt->execute(['id' => (int) $ticket['id']]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            flash_set('errors', ['client.error.save' => true]);
            redirect('/?route=ticket/track&protocol=' . urlencode($protocol) . '&email=' . urlencode($email));
        }

        flash_set('track_success', true);
        redirect('/?route=ticket/track&protocol=' . urlencode($protocol) . '&email=' . urlencode($email));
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
            'purchase_date', 'purchase_origin', 'issue_description',
        ];

        $data = [];
        foreach ($fields as $field) {
            $data[$field] = trim((string) ($post[$field] ?? ''));
        }
        $data['email'] = strtolower($data['email']);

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

        if ($data['purchase_origin'] !== '' && !in_array($data['purchase_origin'], Product::PURCHASE_ORIGINS, true)) {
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

    /**
     * @param list<array{name: string, type: string, tmp_name: string, error: int, size: int}> $files
     */
    private function storeAttachments(Ticket $ticketModel, int $ticketId, array $files): void
    {
        if ($files === []) {
            return;
        }

        $uploadDir = $this->config['app']['root_path'] . '/public/uploads';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $ticketDir = $uploadDir . '/ticket_' . $ticketId;
        if (!is_dir($ticketDir)) {
            mkdir($ticketDir, 0775, true);
        }

        foreach ($files as $file) {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $storedName = sprintf('%s_%s.%s', date('YmdHis'), bin2hex(random_bytes(4)), $ext);
            $destAbs = $ticketDir . '/' . $storedName;
            $destRel = 'uploads/ticket_' . $ticketId . '/' . $storedName;

            // Support both real uploads and programmatic test copies.
            $moved = false;
            if (is_uploaded_file($file['tmp_name'])) {
                $moved = move_uploaded_file($file['tmp_name'], $destAbs);
            } elseif (is_file($file['tmp_name'])) {
                $moved = copy($file['tmp_name'], $destAbs);
            }

            if (!$moved) {
                throw new \RuntimeException('Failed to store attachment: ' . $file['name']);
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($destAbs) ?: $file['type'];

            $ticketModel->addAttachment($ticketId, $file['name'], $destRel, $mime);
        }
    }

    private function detectLocale(): string
    {
        $cookie = $_COOKIE['pls_lang'] ?? '';
        if ($cookie === 'en-US' || $cookie === 'pt-BR') {
            return $cookie;
        }

        return (string) ($this->config['app']['locale'] ?? 'pt-BR');
    }
}
