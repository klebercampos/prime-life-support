<?php

declare(strict_types=1);

namespace App\Modules\Access\Controllers;

use App\Helpers\Visibility;
use App\Modules\Access\Services\MagicLinkService;
use App\Modules\Access\Services\ParticipantAccess;
use App\Modules\Access\Services\ParticipantGate;
use App\Modules\Access\Services\TokenExchange;
use App\Modules\Access\Services\VerificationService;
use App\Modules\Attachments\Services\FileStorage;
use App\Modules\Tickets\Repositories\Ticket;
use App\Modules\Tickets\Repositories\TicketEvent;
use PDO;

/**
 * Minimal screens for e-mail confirmation, magic links and the participant session.
 */
final class AccessController
{
    private const MAX_UPLOAD_BYTES = 5_242_880;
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

    public function linkForm(): void
    {
        $this->render('link', __('access.link.title'), [
            'errors' => flash_get('errors', []),
            'notice' => flash_get('access_notice'),
        ]);
    }

    public function linkSubmit(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['access.error.csrf' => true]);
            redirect('/?route=access/link');
        }

        $email = trim((string) ($_POST['email'] ?? ''));
        $protocol = trim((string) ($_POST['protocol'] ?? ''));
        (new MagicLinkService($this->db))->request($email, $protocol !== '' ? $protocol : null, client_ip());
        flash_set('access_notice', 'access.magic.sent');
        redirect('/?route=access/link');
    }

    public function verifyForm(): void
    {
        $this->render('verify', __('access.verify.title'), [
            'errors' => flash_get('errors', []),
            'notice' => flash_get('access_notice'),
        ]);
    }

    public function verifySubmit(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['access.error.csrf' => true]);
            redirect('/?route=access/verify');
        }

        $result = (new VerificationService($this->db))->confirmCode(
            (string) ($_POST['email'] ?? ''),
            (string) ($_POST['code'] ?? '')
        );
        $this->afterConfirm($result);
    }

    public function resend(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['access.error.csrf' => true]);
            redirect('/?route=access/verify');
        }

        $result = (new VerificationService($this->db))->resend(
            (string) ($_POST['email'] ?? ''),
            $this->locale()
        );
        flash_set('access_notice', (string) $result['message_key']);
        redirect('/?route=access/verify');
    }

    public function enter(): void
    {
        header('Referrer-Policy: no-referrer');
        $result = (new TokenExchange($this->db))->redeem((string) ($_GET['token'] ?? ''));
        if (empty($result['ok'])) {
            flash_set('errors', ['access.error.link_invalid' => true]);
            redirect('/?route=access/link');
        }
        $this->redirectAfterEntry((int) ($result['ticket_id'] ?? 0));
    }

    public function tickets(): void
    {
        $email = (new ParticipantGate($this->db))->requireEmail();
        if ($email === null) {
            return;
        }
        $access = new ParticipantAccess($this->db);
        $protocol = trim((string) ($_GET['protocol'] ?? ''));
        if ($protocol !== '') {
            $id = $access->idForProtocol($email, $protocol);
            if ($id !== null) {
                redirect('/?route=access/ticket&id=' . $id);
            }
        }
        $this->render('tickets', __('access.tickets.title'), [
            'tickets' => $access->listFor($email),
        ]);
    }

    public function ticket(): void
    {
        $email = (new ParticipantGate($this->db))->requireEmail();
        if ($email === null) {
            return;
        }
        $view = (new ParticipantAccess($this->db))->present((int) ($_GET['id'] ?? 0), $email);
        if ($view === null) {
            flash_set('errors', ['access.error.unavailable' => true]);
            redirect('/?route=access/tickets');
        }
        $this->render('ticket', __('access.protocol.label'), [
            'ticket' => $view['ticket'],
            'messages' => $view['messages'],
            'attachments' => $view['attachments'],
            'events' => $view['events'],
            'rmas' => $view['rmas'],
            'errors' => flash_get('errors', []),
            'notice' => flash_get('access_notice'),
        ]);
    }

    public function message(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['access.error.csrf' => true]);
            redirect('/?route=access/link');
        }
        $email = (new ParticipantGate($this->db))->email();
        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        if ($email === null || !(new ParticipantAccess($this->db))->canOpen($ticketId, $email)) {
            flash_set('errors', ['access.error.unavailable' => true]);
            redirect('/?route=access/link');
        }

        $message = trim((string) ($_POST['message'] ?? ''));
        if (mb_strlen($message) < 3) {
            flash_set('errors', ['access.error.message' => true]);
            redirect('/?route=access/ticket&id=' . $ticketId);
        }

        $files = $this->normalizeUploadedFiles($_FILES['attachments'] ?? null);
        if ($this->uploadsInvalid($files)) {
            flash_set('errors', ['access.error.message' => true]);
            redirect('/?route=access/ticket&id=' . $ticketId);
        }

        $tickets = new Ticket($this->db);
        $ticket = $tickets->findById($ticketId);
        if ($ticket === null) {
            flash_set('errors', ['access.error.unavailable' => true]);
            redirect('/?route=access/tickets');
        }

        $messageId = $tickets->addMessage($ticketId, 'CLIENT', $email, $message, false, Visibility::EVERYONE);
        $stored = $this->storeAttachments($tickets, $ticketId, $files);
        (new TicketEvent($this->db))->record(
            $ticketId,
            'message',
            'message',
            'client',
            $email,
            Visibility::EVERYONE,
            ['key' => 'tickets.event.message']
        );

        $fresh = $tickets->findById($ticketId) ?? $ticket;
        domain_event('message.created', [
            'ticket' => $fresh,
            'message' => $message,
            'visibility' => Visibility::EVERYONE,
            'locale' => $this->locale(),
            'actor_email' => $email,
            'message_id' => $messageId,
        ]);
        foreach ($stored as $file) {
            domain_event('attachment.added', [
                'ticket' => $fresh,
                'file_name' => $file['file_name'],
                'visibility' => Visibility::EVERYONE,
                'locale' => $this->locale(),
                'actor_email' => $email,
                'attachment_id' => $file['id'],
            ]);
        }

        flash_set('access_notice', 'access.ticket.sent');
        redirect('/?route=access/ticket&id=' . $ticketId);
    }

    /**
     * @param array{ok?: bool, message_key?: string, ticket_id?: int} $result
     */
    private function afterConfirm(array $result): void
    {
        if (empty($result['ok'])) {
            flash_set('errors', ['access.error.confirm_failed' => true]);
            redirect('/?route=access/verify');
        }
        $this->redirectAfterEntry((int) ($result['ticket_id'] ?? 0));
    }

    private function redirectAfterEntry(int $ticketId): void
    {
        if ($ticketId > 0) {
            redirect('/?route=access/ticket&id=' . $ticketId);
        }
        redirect('/?route=access/tickets');
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function render(string $view, string $title, array $vars): void
    {
        $pageTitle = $title . ' | ' . ($this->config['app']['name'] ?? '');
        $currentPath = 'access/' . $view;
        $config = $this->config;
        extract($vars, EXTR_SKIP);
        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require __DIR__ . '/../Views/' . $view . '.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    private function locale(): string
    {
        $cookie = (string) ($_COOKIE['pls_lang'] ?? '');

        return $cookie === 'en-US' ? 'en-US' : 'pt-BR';
    }

    /**
     * @param array<string, mixed>|null $filesField
     * @return list<array{name: string, type: string, tmp_name: string, error: int, size: int}>
     */
    private function normalizeUploadedFiles(?array $filesField): array
    {
        if ($filesField === null || !isset($filesField['name']) || !is_array($filesField['name'])) {
            return [];
        }
        $result = [];
        foreach ($filesField['name'] as $i => $name) {
            if ((int) ($filesField['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $result[] = [
                'name' => (string) $name,
                'type' => (string) ($filesField['type'][$i] ?? ''),
                'tmp_name' => (string) ($filesField['tmp_name'][$i] ?? ''),
                'error' => (int) ($filesField['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                'size' => (int) ($filesField['size'][$i] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * @param list<array{name: string, type: string, tmp_name: string, error: int, size: int}> $files
     */
    private function uploadsInvalid(array $files): bool
    {
        if (count($files) > 5) {
            return true;
        }
        foreach ($files as $file) {
            if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > self::MAX_UPLOAD_BYTES) {
                return true;
            }
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                return true;
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
            if (!in_array($mime, self::ALLOWED_MIME, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{name: string, type: string, tmp_name: string, error: int, size: int}> $files
     * @return list<array{id: int, file_name: string}>
     */
    private function storeAttachments(Ticket $tickets, int $ticketId, array $files): array
    {
        if ($files === []) {
            return [];
        }
        $storage = new FileStorage((string) ($this->config['app']['root_path'] ?? dirname(__DIR__, 4)));
        $stored = [];
        foreach ($files as $file) {
            $key = $storage->storeTicketFile($ticketId, $file['tmp_name'], $file['name'], true);
            $id = $tickets->addAttachment(
                $ticketId,
                $file['name'],
                $key,
                $file['type'],
                $key,
                null,
                Visibility::EVERYONE
            );
            $stored[] = ['id' => $id, 'file_name' => $file['name']];
        }

        return $stored;
    }
}
