<?php

declare(strict_types=1);

namespace App\Modules\Portal\Controllers;

use App\Helpers\FileStorage;
use App\Helpers\Visibility;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Modules\Access\Services\AccessConfig;
use App\Modules\Access\Services\MagicLinkService;
use App\Modules\Access\Services\ParticipantAccess;
use App\Modules\Access\Services\ParticipantGate;
use App\Modules\Access\Services\TokenExchange;
use App\Modules\Access\Services\VerificationService;
use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Portal\Services\PlainPdf;
use App\Modules\Rma\Repositories\Rma;
use App\Modules\Tickets\Services\TicketStatus;
use PDO;
use Throwable;

/**
 * Public follow-up screens. Access rules stay in the Access services.
 */
final class FollowController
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

    public function track(): void
    {
        $this->page('track_ticket', __('portal.track.title'), 'ticket/track', [
            'errors' => flash_get('errors', []),
            'notice' => flash_get('portal_notice'),
            'email' => trim((string) ($_GET['email'] ?? '')),
            'protocol' => trim((string) ($_GET['protocol'] ?? '')),
        ]);
    }

    public function lookup(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=ticket/track');
        }

        $email = trim((string) ($_POST['email'] ?? ''));
        $protocol = trim((string) ($_POST['protocol'] ?? ''));
        (new MagicLinkService($this->db))->request($email, $protocol !== '' ? $protocol : null, client_ip());
        flash_set('portal_notice', 'portal.track.sent');
        redirect('/?route=ticket/track');
    }

    public function verifyForm(): void
    {
        $this->page('verify', __('portal.verify.title'), 'access/verify', [
            'errors' => flash_get('errors', []),
            'notice' => flash_get('portal_notice') ?: flash_get('access_notice'),
            'email' => (string) ($_SESSION['portal_verify_email'] ?? ''),
            'cooldown' => (new AccessConfig())->resendCooldown(),
        ]);
    }

    public function verifySubmit(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=access/verify');
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $_SESSION['portal_verify_email'] = $email;
        $result = (new VerificationService($this->db))->confirmCode($email, (string) ($_POST['code'] ?? ''));
        if (empty($result['ok'])) {
            flash_set('errors', [(string) ($result['message_key'] ?? 'access.error.confirm_failed') => true]);
            redirect('/?route=access/verify');
        }

        $this->rememberReady((int) ($result['ticket_id'] ?? 0), (string) ($result['protocol'] ?? ''));
        redirect('/?route=ticket/ready');
    }

    public function resend(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=access/verify');
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? $_SESSION['portal_verify_email'] ?? '')));
        $_SESSION['portal_verify_email'] = $email;
        (new VerificationService($this->db))->resend($email, $this->locale());
        flash_set('portal_notice', 'portal.verify.sent');
        redirect('/?route=access/verify');
    }

    public function enter(): void
    {
        header('Referrer-Policy: no-referrer');
        $result = (new TokenExchange($this->db))->redeem((string) ($_GET['token'] ?? ''));
        if (empty($result['ok'])) {
            flash_set('errors', ['access.error.link_invalid' => true]);
            redirect('/?route=ticket/track');
        }

        $ticketId = (int) ($result['ticket_id'] ?? 0);
        if ((string) ($result['message_key'] ?? '') === 'access.verified') {
            $protocol = '';
            $email = (new ParticipantGate($this->db))->email() ?? '';
            if ($ticketId > 0 && $email !== '') {
                $view = (new ParticipantAccess($this->db))->present($ticketId, $email);
                $protocol = (string) ($view['ticket']['protocol'] ?? '');
            }
            $this->rememberReady($ticketId, $protocol);
            redirect('/?route=ticket/ready');
        }

        redirect($ticketId > 0 ? '/?route=access/ticket&id=' . $ticketId : '/?route=access/tickets');
    }

    public function ready(): void
    {
        $ready = $_SESSION['portal_ready'] ?? null;
        if (!is_array($ready) || (string) ($ready['protocol'] ?? '') === '') {
            redirect('/?route=access/tickets');
        }
        $this->page('ready', __('portal.ready.title'), 'ticket/ready', [
            'protocol' => (string) $ready['protocol'],
            'ticketId' => (int) ($ready['ticket_id'] ?? 0),
        ]);
    }

    public function tickets(): void
    {
        $email = (new ParticipantGate($this->db))->requireEmail();
        if ($email === null) {
            return;
        }
        $this->page('tickets', __('portal.list.title'), 'access/tickets', [
            'tickets' => (new ParticipantAccess($this->db))->listFor($email),
        ]);
    }

    public function ticket(): void
    {
        $email = (new ParticipantGate($this->db))->requireEmail();
        if ($email === null) {
            return;
        }
        $ticketId = (int) ($_GET['id'] ?? 0);
        $view = (new ParticipantAccess($this->db))->present($ticketId, $email);
        if ($view === null) {
            flash_set('errors', ['portal.unavailable' => true]);
            redirect('/?route=access/tickets');
        }

        $code = TicketStatus::codeOf($view['ticket']);
        $rma = $this->issuedRma($view['rmas']);
        $this->page('ticket', (string) ($view['ticket']['protocol'] ?? ''), 'access/ticket', [
            'ticket' => $view['ticket'],
            'timeline' => $this->timeline($view['messages'], $view['events']),
            'attachments' => $view['attachments'],
            'rma' => $rma,
            'nextKey' => $this->nextKey($code),
            'progress' => $this->progress($code),
            'participants' => $this->participants($ticketId),
            'ship' => $this->shipLines($rma),
            'errors' => flash_get('errors', []),
            'notice' => flash_get('portal_notice'),
        ]);
    }

    public function message(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=ticket/track');
        }
        $email = (new ParticipantGate($this->db))->email();
        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        if ($email === null || !(new ParticipantAccess($this->db))->canOpen($ticketId, $email)) {
            flash_set('errors', ['portal.unavailable' => true]);
            redirect('/?route=ticket/track');
        }

        $message = trim((string) ($_POST['message'] ?? ''));
        $files = $this->normalizeUploadedFiles($_FILES['attachments'] ?? null);
        $errors = [];
        if (mb_strlen($message) < 3) {
            $errors['portal.message_short'] = true;
        }
        $errors = array_merge($errors, $this->validateUploads($files));
        if ($errors !== []) {
            flash_set('errors', $errors);
            redirect('/?route=access/ticket&id=' . $ticketId);
        }

        $tickets = new Ticket($this->db);
        $ticket = $tickets->findById($ticketId);
        if ($ticket === null) {
            flash_set('errors', ['portal.unavailable' => true]);
            redirect('/?route=access/tickets');
        }

        try {
            $this->db->beginTransaction();
            $messageId = $tickets->addMessage(
                $ticketId,
                'CLIENT',
                $email,
                $message,
                false,
                Visibility::ALL_PARTICIPANTS
            );
            $stored = $this->storeAttachments($tickets, $ticketId, $files, $email);
            (new TicketEvent($this->db))->record(
                $ticketId,
                'message',
                'Reply by ' . $email,
                'client',
                $email,
                Visibility::ALL_PARTICIPANTS,
                ['key' => 'tickets.event.reply', 'name' => $email]
            );
            $this->db->commit();
        } catch (Throwable) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            flash_set('errors', ['portal.error.save' => true]);
            redirect('/?route=access/ticket&id=' . $ticketId);
        }

        $fresh = $tickets->findById($ticketId) ?? $ticket;
        domain_event('message.created', [
            'ticket' => $fresh,
            'message' => $message,
            'visibility' => Visibility::ALL_PARTICIPANTS,
            'locale' => $this->locale(),
            'actor_email' => $email,
            'message_id' => $messageId,
        ]);
        foreach ($stored as $file) {
            domain_event('attachment.added', [
                'ticket' => $fresh,
                'file_name' => $file['file_name'],
                'visibility' => Visibility::ALL_PARTICIPANTS,
                'locale' => $this->locale(),
                'actor_email' => $email,
                'attachment_id' => $file['id'],
            ]);
        }

        flash_set('portal_notice', 'portal.message_sent');
        redirect('/?route=access/ticket&id=' . $ticketId);
    }

    public function invite(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=ticket/track');
        }
        $actor = (new ParticipantGate($this->db))->email();
        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        if ($actor === null || !(new ParticipantAccess($this->db))->canOpen($ticketId, $actor)) {
            flash_set('errors', ['portal.unavailable' => true]);
            redirect('/?route=ticket/track');
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $email === $actor) {
            flash_set('errors', ['portal.error.colleague' => true]);
            redirect('/?route=access/ticket&id=' . $ticketId);
        }

        $participants = new ParticipantsService($this->db);
        $max = (new AccessConfig())->maxParticipants();
        $known = $participants->findByTicketEmail($ticketId, $email);
        if ($known === null && count($participants->emailsForTicket($ticketId)) >= $max) {
            flash_set('errors', ['portal.invite_limit' => true]);
            redirect('/?route=access/ticket&id=' . $ticketId);
        }

        (new VerificationService($this->db))->begin($ticketId, $email, $email, [], $this->locale());
        flash_set('portal_notice', 'portal.invite_sent');
        redirect('/?route=access/ticket&id=' . $ticketId);
    }

    public function tracking(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=ticket/track');
        }
        $email = (new ParticipantGate($this->db))->email();
        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $back = '/?route=access/ticket&id=' . $ticketId;
        if ($email === null || !(new ParticipantAccess($this->db))->canOpen($ticketId, $email)) {
            flash_set('errors', ['portal.unavailable' => true]);
            redirect('/?route=ticket/track');
        }

        $number = trim((string) ($_POST['rma_number'] ?? ''));
        $code = trim((string) ($_POST['tracking_number'] ?? ''));
        $view = (new ParticipantAccess($this->db))->present($ticketId, $email);
        $visible = $view === null ? null : $this->issuedRma($view['rmas']);
        if ($visible === null || $number === '' || $number !== (string) $visible['rma_number']) {
            flash_set('errors', ['portal.unavailable' => true]);
            redirect($back);
        }
        if ($code === '') {
            redirect($back);
        }

        $record = (new Rma($this->db))->findByNumber($number);
        if ($record === null || (int) ($record['ticket_id'] ?? 0) !== $ticketId) {
            flash_set('errors', ['portal.unavailable' => true]);
            redirect($back);
        }
        (new Rma($this->db))->updateLifecycle((int) $record['id'], [
            'tracking_number' => mb_substr($code, 0, 100),
        ]);
        flash_set('portal_notice', 'portal.rma.saved');
        redirect($back);
    }

    public function pdf(): void
    {
        $email = (new ParticipantGate($this->db))->requireEmail();
        if ($email === null) {
            return;
        }
        $ticketId = (int) ($_GET['id'] ?? 0);
        $view = (new ParticipantAccess($this->db))->present($ticketId, $email);
        $rma = $view === null ? null : $this->issuedRma($view['rmas']);
        if ($rma === null) {
            flash_set('errors', ['portal.unavailable' => true]);
            redirect('/?route=access/tickets');
        }

        $lines = [
            __('portal.rma.number') . ': ' . (string) $rma['rma_number'],
            __('rma.status.' . (string) ($rma['status'] ?? 'issued')),
            '',
            __('portal.rma.address'),
        ];
        foreach ($this->shipLines() as $line) {
            $lines[] = $line;
        }
        $pdf = PlainPdf::page($lines);
        $name = 'rma-' . preg_replace('/[^A-Za-z0-9_-]+/', '', (string) $rma['rma_number']) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Length: ' . (string) strlen($pdf));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        echo $pdf;
        exit;
    }

    public function privacy(): void
    {
        $this->page('privacy', __('portal.privacy.title'), 'ticket/privacy', []);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function page(string $view, string $title, string $path, array $vars): void
    {
        $pageTitle = $title . ' | ' . ($this->config['app']['name'] ?? '');
        $currentPath = $path;
        $config = $this->config;
        extract($vars, EXTR_SKIP);
        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/' . $view . '.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    private function rememberReady(int $ticketId, string $protocol): void
    {
        $_SESSION['portal_ready'] = [
            'ticket_id' => $ticketId,
            'protocol' => $protocol,
        ];
    }

    /**
     * @param list<array<string, mixed>> $messages
     * @param list<array<string, mixed>> $events
     * @return list<array{at: string, kind: string, text: string, label: string}>
     */
    private function timeline(array $messages, array $events): array
    {
        $items = [];
        foreach ($messages as $message) {
            if (Visibility::isInternal((string) ($message['visibility'] ?? ''))) {
                continue;
            }
            $items[] = [
                'at' => (string) ($message['created_at'] ?? ''),
                'kind' => 'message',
                'text' => (string) ($message['message'] ?? ''),
                'label' => '',
            ];
        }
        foreach ($events as $event) {
            if (Visibility::isInternal((string) ($event['visibility'] ?? ''))) {
                continue;
            }
            $items[] = [
                'at' => (string) ($event['created_at'] ?? ''),
                'kind' => 'event',
                'text' => event_text($event),
                'label' => '',
            ];
        }
        usort($items, static function (array $a, array $b): int {
            return strcmp($a['at'], $b['at']);
        });
        foreach ($items as $index => $item) {
            if ($item['kind'] === 'message') {
                $items[$index]['label'] = 'portal.issue_label';
                break;
            }
        }

        return $items;
    }

    private function progress(string $code): int
    {
        return match ($code) {
            TicketStatus::IN_REVIEW => 2,
            TicketStatus::IN_PROGRESS, TicketStatus::WAITING_CUSTOMER => 3,
            TicketStatus::RESOLVED, TicketStatus::CLOSED => 4,
            default => 1,
        };
    }

    private function nextKey(string $code): string
    {
        $key = 'portal.next.' . $code;
        $text = __($key);

        return $text === $key ? 'portal.next.open' : $key;
    }

    /**
     * @param list<array<string, mixed>> $rmas
     * @return array<string, mixed>|null
     */
    private function issuedRma(array $rmas): ?array
    {
        foreach ($rmas as $rma) {
            $status = (string) ($rma['status'] ?? '');
            if (!in_array($status, ['draft', 'cancelled'], true)) {
                return $rma;
            }
        }

        return null;
    }

    /**
     * @return list<array{email: string, name: string, status: string}>
     */
    private function participants(int $ticketId): array
    {
        $service = new ParticipantsService($this->db);
        $out = [];
        foreach ($service->emailsForTicket($ticketId) as $email) {
            $row = $service->findByTicketEmail($ticketId, $email);
            if ($row === null || (string) ($row['status'] ?? '') === 'removed') {
                continue;
            }
            $status = (string) ($row['status'] ?? '') === 'active' ? 'active' : 'pending';
            $out[] = [
                'email' => $email,
                'name' => (string) ($row['name'] ?? ''),
                'status' => $status,
            ];
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function shipLines(?array $rma = null): array
    {
        $snapshot = is_array($rma['snapshot_json'] ?? null) ? $rma['snapshot_json'] : null;
        if (!is_array($snapshot) && is_string($rma['snapshot_json'] ?? null)) {
            $decoded = json_decode((string) $rma['snapshot_json'], true);
            $snapshot = is_array($decoded) ? $decoded : null;
        }
        if (is_array($snapshot['return_address'] ?? null)) {
            $lines = [];
            foreach (['line1', 'attention', 'phone'] as $key) {
                $value = trim((string) ($snapshot['return_address'][$key] ?? ''));
                if ($value !== '') {
                    $lines[] = $value;
                }
            }
            if ($lines !== []) {
                return $lines;
            }
        }
        $company = $this->config['company'] ?? [];
        $lines = [];
        foreach (['name', 'address', 'attention', 'phone'] as $key) {
            $value = trim((string) ($company[$key] ?? ''));
            if ($value !== '') {
                $lines[] = $value;
            }
        }

        return $lines;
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
     * @return array<string, bool>
     */
    private function validateUploads(array $files): array
    {
        $errors = [];
        if (count($files) > 5) {
            return ['portal.error.upload_limit' => true];
        }
        foreach ($files as $file) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors['portal.error.upload'] = true;
                continue;
            }
            if ($file['size'] > self::MAX_UPLOAD_BYTES) {
                $errors['portal.error.upload_size'] = true;
                continue;
            }
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, self::ALLOWED_EXTENSIONS, true) || substr_count($file['name'], '.') > 1) {
                $errors['portal.error.upload_type'] = true;
                continue;
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
            if (!in_array($mime, self::ALLOWED_MIME, true)) {
                $errors['portal.error.upload_type'] = true;
            }
        }

        return $errors;
    }

    /**
     * @param list<array{name: string, type: string, tmp_name: string, error: int, size: int}> $files
     * @return list<array{id: int, file_name: string}>
     */
    private function storeAttachments(Ticket $tickets, int $ticketId, array $files, string $actor): array
    {
        if ($files === []) {
            return [];
        }
        $storage = new FileStorage((string) ($this->config['app']['root_path'] ?? dirname(__DIR__, 4)));
        $events = new TicketEvent($this->db);
        $stored = [];
        foreach ($files as $file) {
            $key = $storage->storeTicketFile($ticketId, $file['tmp_name'], $file['name'], is_uploaded_file($file['tmp_name']));
            $id = $tickets->addAttachment(
                $ticketId,
                $file['name'],
                'private/' . $key,
                $file['type'],
                $key,
                null,
                Visibility::ALL_PARTICIPANTS
            );
            $events->record(
                $ticketId,
                'attachment',
                'Attachment uploaded: ' . $file['name'],
                'client',
                $actor,
                Visibility::ALL_PARTICIPANTS,
                ['key' => 'tickets.event.attachment', 'file_name' => $file['name']]
            );
            $stored[] = ['id' => $id, 'file_name' => $file['name']];
        }

        return $stored;
    }

    private function locale(): string
    {
        $cookie = (string) ($_COOKIE['pls_lang'] ?? '');

        return $cookie === 'en-US' ? 'en-US' : 'pt-BR';
    }
}
