<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Controllers;

use App\Core\AuditLog;
use App\Helpers\Auth;
use App\Helpers\NotificationService;
use App\Helpers\Visibility;
use App\Modules\Attachments\Services\FileStorage;
use App\Modules\Notifications\Services\NotificationRecipients;
use App\Modules\Tickets\Services\TicketMerge;
use App\Models\AccessToken;
use App\Models\AppSetting;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Rma;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketParticipant;
use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Tickets\Services\TicketStatus;
use App\Modules\Tickets\Services\TicketStatusMachine;
use App\Models\User;
use PDO;
use Throwable;

final class AdminController
{
    public function __construct(
        private readonly PDO $db,
        private readonly array $config,
        private readonly Auth $auth
    ) {
    }

    public function dashboard(): void
    {
        (new \App\Modules\Dashboard\Controllers\DashboardController(
            $this->db,
            $this->config,
            $this->auth
        ))->index();
    }

    public function equipment(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $serial = trim((string) ($_GET['serial'] ?? ''));
        $history = [
            'serial' => $serial,
            'tickets' => [],
            'rmas' => [],
        ];
        if ($serial !== '') {
            $history = (new Ticket($this->db))->historyBySerial($serial);
        }
        $errors = flash_get('errors', []);
        $pageTitle = 'Equipamento | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin/equipment';
        $config = $this->config;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/Equipment/Views/equipment.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function export(): void
    {
        $user = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_FINANCE]);
        $filters = \App\Modules\Dashboard\Services\DashboardFilters::fromQuery($_GET);
        $tickets = (new \App\Modules\Dashboard\Services\TicketListQuery($this->db))->all(
            $filters,
            (int) $user['id'],
            (string) ($user['name'] ?? '')
        );

        $filename = 'prime-tickets-' . date('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: private, no-store');

        $out = fopen('php://output', 'w');
        if ($out === false) {
            http_response_code(500);
            echo 'Export failed';
            exit;
        }
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'protocol', 'status', 'company_name', 'contact_person', 'email',
            'serial_number', 'assigned_to', 'distributor', 'end_customer_org',
            'created_at', 'updated_at',
        ], ';');
        foreach ($tickets as $row) {
            fputcsv($out, [
                $row['protocol'] ?? '',
                $row['status'] ?? '',
                $row['company_name'] ?? '',
                $row['contact_person'] ?? '',
                $row['email'] ?? '',
                $row['serial_number'] ?? '',
                $row['assigned_to'] ?? '',
                $row['distributor_name'] ?? '',
                $row['end_customer_org_name'] ?? '',
                $row['created_at'] ?? '',
                $row['updated_at'] ?? '',
            ], ';');
        }
        fclose($out);
        exit;
    }

    public function show(): void
    {
        $authUser = $this->auth->requireLogin([
            Auth::ROLE_ADMIN,
            Auth::ROLE_AGENT,
            Auth::ROLE_DISTRIBUTOR,
            Auth::ROLE_FINANCE,
        ]);
        $id = (int) ($_GET['id'] ?? 0);
        $ticketModel = new Ticket($this->db);
        $ticket = $id > 0 ? $ticketModel->findById($id) : null;

        if ($ticket === null || TicketStatus::codeOf($ticket) === TicketStatus::UNVERIFIED) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $isDistributor = ($authUser['role'] ?? '') === Auth::ROLE_DISTRIBUTOR;
        if ($isDistributor && !$this->distributorCanViewTicket($authUser, (int) $ticket['id'], $ticket)) {
            flash_set('errors', ['auth.error.forbidden' => true]);
            redirect('/?route=admin');
        }

        if (!$isDistributor && empty($ticket['is_notified'])) {
            $ticketModel->markNotified((int) $ticket['id']);
            $ticket['is_notified'] = 1;
        }

        $role = (string) ($authUser['role'] ?? '');
        $viewer = $isDistributor ? 'distributor' : 'prime';
        $allowed = Visibility::allowedForViewer($viewer);
        $ticketId = (int) $ticket['id'];
        $messages = $ticketModel->getMessages(
            $ticketId,
            !$isDistributor,
            $isDistributor ? $allowed : null
        );
        $attachments = $this->decorateAttachments(
            $ticketModel->getAttachments($ticketId, $isDistributor ? $allowed : null)
        );
        $events = (new TicketEvent($this->db))->listByTicket(
            $ticketId,
            $isDistributor ? $allowed : null
        );
        $rmaRecords = (new Rma($this->db))->findByTicketId($ticketId);
        $participants = (new TicketParticipant($this->db))->listByTicket($ticketId);
        $invites = $isDistributor
            ? []
            : (new AccessToken($this->db))->listByTicket($ticketId, AccessToken::PURPOSE_INVITE);
        $participantRoles = ['requester', 'end_customer', 'distributor', 'observer'];
        $staffUsers = $isDistributor ? [] : (new User($this->db))->listStaff(true);
        $canAssign = in_array($role, [Auth::ROLE_ADMIN, Auth::ROLE_AGENT], true);
        $canStatus = $canAssign;
        $canMerge = $canAssign;
        $canIssueRma = $canAssign && TicketStatus::codeOf($ticket) !== TicketStatus::CLOSED;
        $rmaIssueReason = $canIssueRma ? '' : 'tickets.rma.blocked_status';
        $canUndo = $role === Auth::ROLE_ADMIN;
        $canReply = in_array($role, [Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_DISTRIBUTOR], true);
        $canNote = in_array($role, [Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_FINANCE], true);
        $canClaim = $canAssign && empty($ticket['assigned_to_user_id']);
        $statusOptions = $canStatus
            ? (new TicketStatusMachine($this->db))->allowedTargets(TicketStatus::codeOf($ticket))
            : [];
        $replyRecipients = $canReply
            ? (new NotificationRecipients($this->db))->forVisibility(
                $ticket,
                Visibility::EVERYONE,
                (string) ($authUser['email'] ?? '')
            )
            : [];
        $itemNumber = Ticket::itemNumber($ticket);
        $duplicateTicket = $this->linkedTicket((int) ($ticket['possible_duplicate_of'] ?? 0), $ticketId);
        $mergedInto = $this->linkedTicket((int) ($ticket['merged_into_ticket_id'] ?? 0), $ticketId);
        $mergedSources = $ticketModel->listMergedSources($ticketId);
        $originProtocols = $ticketModel->protocolsByIds($this->originIds($messages, $attachments, $participants));
        $activeTab = $this->ticketTab((string) ($_GET['tab'] ?? 'conversation'));
        $openMerge = (string) ($_GET['merge'] ?? '') === '1';
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);
        $isDistributorPortal = $isDistributor;

        $pageTitle = ($ticket['protocol'] ?? 'Ticket') . ' | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;
        $pageScripts = ['/js/ticket-detail.js'];

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/ticket_detail.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function assign(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $id = (int) ($_POST['ticket_id'] ?? 0);
        $userId = (int) ($_POST['assigned_user_id'] ?? 0);
        $ticketModel = new Ticket($this->db);
        $ticket = $id > 0 ? $ticketModel->findById($id) : null;
        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $prevUserId = !empty($ticket['assigned_to_user_id']) ? (int) $ticket['assigned_to_user_id'] : null;
        $assignee = null;

        try {
            if ($userId <= 0) {
                $ticketModel->assignToUser($id, null, null);
                (new TicketEvent($this->db))->record(
                    $id,
                    'assignment_cleared',
                    'Assignee cleared',
                    'agent',
                    (string) ($authUser['name'] ?? ''),
                    Visibility::PRIVATE_INTERNAL,
                    ['from_user_id' => $prevUserId]
                );
            } else {
                $assignee = (new User($this->db))->findById($userId);
                if ($assignee === null
                    || empty($assignee['is_active'])
                    || !in_array(($assignee['role'] ?? ''), [Auth::ROLE_ADMIN, Auth::ROLE_AGENT], true)
                ) {
                    flash_set('errors', ['admin.error.assignee' => true]);
                    redirect('/?route=admin/ticket&id=' . $id);
                }

                $ticketModel->assignToUser($id, $userId, (string) $assignee['name']);
                (new TicketEvent($this->db))->record(
                    $id,
                    'assigned',
                    'Assigned to ' . $assignee['name'],
                    'agent',
                    (string) ($authUser['name'] ?? ''),
                    Visibility::PRIVATE_INTERNAL,
                    [
                        'from_user_id' => $prevUserId,
                        'to_user_id' => $userId,
                        'to_name' => $assignee['name'],
                    ]
                );

                (new AuditLog($this->db))->record(
                    'assignment',
                    'ticket',
                    (string) $id,
                    $prevUserId !== null ? 'user_id=' . $prevUserId : 'unassigned',
                    'user_id=' . $userId . '; name=' . $assignee['name'],
                    (int) ($authUser['id'] ?? 0),
                    (string) ($authUser['email'] ?? ''),
                    client_ip()
                );

                if ($prevUserId !== $userId) {
                    $fresh = $ticketModel->findById($id) ?? $ticket;
                    $locale = ($_COOKIE['pls_lang'] ?? 'pt-BR') === 'en-US' ? 'en-US' : 'pt-BR';
                    $previous = null;
                    if ($prevUserId !== null && $prevUserId > 0) {
                        $previous = (new User($this->db))->findById($prevUserId);
                    }
                    domain_event('ticket.assigned', [
                        'ticket' => $fresh,
                        'assignee' => $assignee,
                        'previous' => is_array($previous) ? $previous : null,
                        'locale' => $locale,
                        'claimed' => false,
                    ]);
                }
            }
            flash_set('admin_success', 'assigned');
        } catch (Throwable $e) {
            flash_set('errors', ['admin.error.save' => true]);
        }

        redirect('/?route=admin/ticket&id=' . $id);
    }

    public function claim(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $id = (int) ($_POST['ticket_id'] ?? 0);
        $ticketModel = new Ticket($this->db);
        $ticket = $id > 0 ? $ticketModel->findById($id) : null;
        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $userId = (int) ($authUser['id'] ?? 0);
        $userName = (string) ($authUser['name'] ?? 'Agent');
        if ($userId <= 0) {
            flash_set('errors', ['admin.error.save' => true]);
            redirect('/?route=admin/ticket&id=' . $id);
        }

        $ok = $ticketModel->claimForUser($id, $userId, $userName);
        if (!$ok) {
            flash_set('errors', ['admin.error.claim_taken' => true]);
            redirect('/?route=admin/ticket&id=' . $id);
        }

        (new TicketEvent($this->db))->record(
            $id,
            'claimed',
            'Claimed by ' . $userName,
            'agent',
            $userName,
            Visibility::PRIVATE_INTERNAL,
            ['to_user_id' => $userId]
        );

        $fresh = $ticketModel->findById($id) ?? $ticket;
        $locale = ($_COOKIE['pls_lang'] ?? 'pt-BR') === 'en-US' ? 'en-US' : 'pt-BR';
        domain_event('ticket.assigned', [
            'ticket' => $fresh,
            'assignee' => [
                'id' => $userId,
                'name' => $userName,
                'email' => (string) ($authUser['email'] ?? ''),
            ],
            'previous' => null,
            'locale' => $locale,
            'claimed' => true,
        ]);

        flash_set('admin_success', 'claimed');
        redirect('/?route=admin/ticket&id=' . $id);
    }

    public function addParticipant(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $orgId = (int) ($_POST['organization_id'] ?? 0);
        $role = trim((string) ($_POST['participant_role'] ?? ''));

        if ($ticketId <= 0 || $orgId <= 0 || !in_array($role, ParticipantsService::ROLES, true)) {
            flash_set('errors', ['org.error.participant_invalid' => true]);
            redirect('/?route=admin/ticket&id=' . $ticketId);
        }

        try {
            (new ParticipantsService($this->db))->add([
                'ticket_id' => $ticketId,
                'organization_id' => $orgId,
                'participant_role' => $role,
                'can_view' => 1,
                'can_message' => $role === 'observer' ? 0 : 1,
            ]);
            (new TicketEvent($this->db))->record(
                $ticketId,
                'participant_added',
                'Participant added: ' . $role,
                'agent',
                $this->auth->user()['name'] ?? null,
                Visibility::PRIVATE_INTERNAL,
                ['organization_id' => $orgId, 'role' => $role]
            );
            flash_set('admin_success', 'participant');
        } catch (Throwable $e) {
            flash_set('errors', ['admin.error.save' => true]);
        }

        redirect('/?route=admin/ticket&id=' . $ticketId);
    }

    public function removeParticipant(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $participantId = (int) ($_POST['participant_id'] ?? 0);
        if ($participantId > 0) {
            $removedEmail = (new ParticipantsService($this->db))->retire($participantId);
            if (is_string($removedEmail) && $removedEmail !== '') {
                (new \App\Modules\Access\Services\ParticipantSession($this->db))->revokeEmail($removedEmail);
            }
            (new TicketEvent($this->db))->record(
                $ticketId,
                'participant_removed',
                'Participant removed #' . $participantId,
                'agent',
                $this->auth->user()['name'] ?? null,
                Visibility::PRIVATE_INTERNAL
            );
            flash_set('admin_success', 'participant_removed');
        }
        $this->backToTicket($ticketId, 'participants');
    }

    public function createInvite(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $email = strtolower(trim((string) ($_POST['invite_email'] ?? '')));
        $participantRole = trim((string) ($_POST['participant_role'] ?? $_POST['viewer_role'] ?? 'end_customer'));
        if (!in_array($participantRole, ['requester', 'end_customer', 'distributor', 'observer'], true)) {
            $participantRole = 'end_customer';
        }
        $viewerRole = $participantRole === 'distributor' ? 'distributor' : 'end_customer';

        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findById($ticketId);
        if ($ticket === null || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash_set('errors', ['admin.error.invite' => true]);
            redirect('/?route=admin/ticket&id=' . $ticketId);
        }

        $added = (new ParticipantsService($this->db))->addEmail(
            $ticketId,
            $email,
            $email,
            'pending',
            $participantRole,
            (new \App\Modules\Access\Services\AccessConfig())->maxParticipants()
        );
        if ($added <= 0) {
            flash_set('errors', ['admin.error.invite' => true]);
            redirect('/?route=admin/ticket&id=' . $ticketId);
        }

        $ttl = (int) ($this->config['security']['invite_ttl'] ?? 2_592_000);
        $created = (new AccessToken($this->db))->create(
            AccessToken::PURPOSE_INVITE,
            $ticketId,
            null,
            $email,
            (int) $authUser['id'],
            $ttl,
            $viewerRole
        );

        (new TicketEvent($this->db))->record(
            $ticketId,
            'invite_created',
            'Invite created for ' . $email . ' (' . $viewerRole . ')',
            'agent',
            (string) $authUser['name'],
            Visibility::PRIVATE_INTERNAL,
            ['email' => $email, 'viewer_role' => $viewerRole]
        );

        $baseUrl = rtrim((string) ($this->config['app']['url'] ?? ''), '/');
        if ($baseUrl === '') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            $baseUrl = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $accessUrl = $baseUrl . '/?route=ticket/track&token=' . urlencode($created['plain']);

        $locale = ($_COOKIE['pls_lang'] ?? 'pt-BR') === 'en-US' ? 'en-US' : 'pt-BR';
        domain_event('participant.invited', [
            'ticket' => $ticket,
            'email' => $email,
            'access_url' => $accessUrl,
            'viewer_role' => $viewerRole,
            'locale' => $locale,
        ]);

        flash_set('admin_success', 'invite');
        $this->backToTicket($ticketId, 'participants');
    }

    public function resendInvite(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $participantId = (int) ($_POST['participant_id'] ?? 0);
        $row = $participantId > 0 ? (new ParticipantsService($this->db))->findById($participantId) : null;
        if ($row === null || (int) ($row['ticket_id'] ?? 0) !== $ticketId) {
            flash_set('errors', ['admin.error.invite' => true]);
            $this->backToTicket($ticketId, 'participants');
        }
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        $_POST['invite_email'] = $email;
        $_POST['participant_role'] = (string) ($row['participant_role'] ?? 'end_customer');
        $_POST['ticket_id'] = (string) $ticketId;
        $this->createInvite();
    }

    public function revokeInvite(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $tokenId = (int) ($_POST['token_id'] ?? 0);
        if ($tokenId > 0) {
            (new AccessToken($this->db))->revoke($tokenId);
            (new TicketEvent($this->db))->record(
                $ticketId,
                'invite_revoked',
                'Invite revoked #' . $tokenId,
                'agent',
                $this->auth->user()['name'] ?? null,
                Visibility::PRIVATE_INTERNAL
            );
            flash_set('admin_success', 'invite_revoked');
        }
        redirect('/?route=admin/ticket&id=' . $ticketId);
    }

    public function updateStatus(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $id = (int) ($_POST['ticket_id'] ?? 0);
        $status = trim((string) ($_POST['status'] ?? ''));
        $closeReason = trim((string) ($_POST['close_reason'] ?? ''));
        $comment = trim((string) ($_POST['comment'] ?? ''));
        $participantMessage = trim((string) ($_POST['participant_message'] ?? ''));
        $sendResolution = !empty($_POST['send_resolution']);

        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findById($id);

        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $machine = new TicketStatusMachine($this->db);
        $from = TicketStatus::codeOf($ticket);
        if (!in_array($status, $machine->allowedTargets($from), true) || $status === TicketStatus::UNVERIFIED) {
            flash_set('errors', ['tickets.error.transition' => true]);
            $this->backToTicket($id, 'conversation');
        }
        $code = $status;
        if ($code === TicketStatus::CLOSED) {
            if ($closeReason === '' || $closeReason === TicketStatus::MERGED || !in_array($closeReason, TicketStatus::CLOSE_REASONS, true)) {
                $closeReason = TicketStatus::COMPLETED;
            }
        } else {
            $closeReason = null;
        }
        if (mb_strlen($comment) > 2000) {
            $comment = mb_substr($comment, 0, 2000);
        }

        try {
            $prevCode = $from;
            $ticketModel->updateStatus($id, $code, [
                'type' => 'agent',
                'name' => (string) ($authUser['name'] ?? ''),
                'close_reason' => $closeReason,
                'comment' => $comment,
            ]);

            if ($code === TicketStatus::CLOSED) {
                $ticketModel->markClosed(
                    $id,
                    (int) ($authUser['id'] ?? 0),
                    (string) ($authUser['name'] ?? '')
                );
            } elseif ($prevCode === TicketStatus::CLOSED) {
                $ticketModel->clearClosed($id);
            }

            (new AuditLog($this->db))->record(
                'status_changed',
                'ticket',
                (string) $id,
                $prevCode,
                $code,
                (int) ($authUser['id'] ?? 0),
                (string) ($authUser['email'] ?? ''),
                client_ip()
            );

            $fresh = $ticketModel->findById($id) ?? $ticket;
            $locale = ($_COOKIE['pls_lang'] ?? 'pt-BR') === 'en-US' ? 'en-US' : 'pt-BR';
            domain_event('ticket.status_changed', [
                'ticket' => $fresh,
                'from' => $prevCode,
                'to' => $code,
                'locale' => $locale,
                'actor_email' => (string) ($authUser['email'] ?? ''),
            ]);

            if (
                $code === TicketStatus::RESOLVED
                && $sendResolution
                && mb_strlen($participantMessage) >= 3
            ) {
                $agentName = (string) ($authUser['name'] ?? '');
                $messageId = $ticketModel->addMessage($id, 'AGENT', $agentName, $participantMessage, false, Visibility::EVERYONE);
                domain_event('message.created', [
                    'ticket' => $fresh,
                    'message' => $participantMessage,
                    'visibility' => Visibility::EVERYONE,
                    'locale' => $locale,
                    'actor_email' => (string) ($authUser['email'] ?? ''),
                    'message_id' => $messageId,
                ]);
            }

            flash_set('admin_success', 'status');
        } catch (Throwable $e) {
            $failed = $e->getMessage();
            $key = ($failed === 'Invalid status transition' || $failed === 'Invalid status')
                ? 'tickets.error.transition'
                : 'admin.error.save';
            flash_set('errors', [$key => true]);
        }

        $this->backToTicket($id, 'conversation');
    }

    public function reply(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_DISTRIBUTOR]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $id = (int) ($_POST['ticket_id'] ?? 0);
        $message = trim((string) ($_POST['message'] ?? ''));
        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findById($id);
        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $isDistributor = ($authUser['role'] ?? '') === Auth::ROLE_DISTRIBUTOR;
        if ($isDistributor && !$this->distributorCanViewTicket($authUser, $id, $ticket)) {
            flash_set('errors', ['auth.error.forbidden' => true]);
            redirect('/?route=admin');
        }
        if ($message === '' || mb_strlen($message) < 3) {
            flash_set('errors', ['tickets.error.message' => true]);
            $this->backToTicket($id, 'conversation');
        }

        $agentName = (string) ($authUser['name'] ?? '');
        $this->storeMessage($ticket, $id, $agentName, $message, false, Visibility::EVERYONE, $isDistributor, $authUser);
        flash_set('admin_success', 'reply');
        $this->backToTicket($id, 'conversation');
    }

    public function note(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_FINANCE]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $id = (int) ($_POST['ticket_id'] ?? 0);
        $message = trim((string) ($_POST['message'] ?? ''));
        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findById($id);
        if ($ticket === null || TicketStatus::codeOf($ticket) === TicketStatus::UNVERIFIED) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }
        if ($message === '' || mb_strlen($message) < 3) {
            flash_set('errors', ['tickets.error.message' => true]);
            $this->backToTicket($id, 'conversation');
        }

        $agentName = (string) ($authUser['name'] ?? '');
        $this->storeMessage($ticket, $id, $agentName, $message, true, Visibility::INTERNAL, false, $authUser);
        flash_set('admin_success', 'note');
        $this->backToTicket($id, 'conversation');
    }

    public function merge(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $id = (int) ($_POST['ticket_id'] ?? 0);
        $otherProtocol = trim((string) ($_POST['other_protocol'] ?? ''));
        $principal = (string) ($_POST['principal'] ?? 'current');
        $tickets = new Ticket($this->db);
        $current = $id > 0 ? $tickets->findById($id) : null;
        $other = $otherProtocol !== '' ? $tickets->findByProtocol($otherProtocol) : null;
        if ($current === null || $other === null) {
            flash_set('errors', ['tickets.error.merge_missing' => true]);
            $this->backToTicket($id, 'conversation');
        }
        $sourceId = $principal === 'other' ? $id : (int) $other['id'];
        $targetId = $principal === 'other' ? (int) $other['id'] : $id;
        $locale = ($_COOKIE['pls_lang'] ?? 'pt-BR') === 'en-US' ? 'en-US' : 'pt-BR';
        $result = (new TicketMerge($this->db))->merge($sourceId, $targetId, [
            'id' => (int) ($authUser['id'] ?? 0),
            'name' => (string) ($authUser['name'] ?? ''),
            'email' => (string) ($authUser['email'] ?? ''),
            'ip' => client_ip(),
        ], $locale);
        if (empty($result['ok'])) {
            flash_set('errors', [(string) ($result['error'] ?? 'tickets.error.merge') => true]);
            $this->backToTicket($id, 'conversation');
        }
        flash_set('admin_success', 'merged');
        $this->backToTicket((int) $result['target_id'], 'conversation');
    }

    public function undoMerge(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $sourceId = (int) ($_POST['source_ticket_id'] ?? 0);
        $returnId = (int) ($_POST['ticket_id'] ?? $sourceId);
        $result = (new TicketMerge($this->db))->undo($sourceId, [
            'id' => (int) ($authUser['id'] ?? 0),
            'name' => (string) ($authUser['name'] ?? ''),
            'email' => (string) ($authUser['email'] ?? ''),
            'ip' => client_ip(),
        ]);
        if (empty($result['ok'])) {
            flash_set('errors', [(string) ($result['error'] ?? 'tickets.error.undo') => true]);
            $this->backToTicket($returnId, 'conversation');
        }
        flash_set('admin_success', 'undone');
        $this->backToTicket($sourceId, 'conversation');
    }

    /**
     * @param array<string, mixed> $ticket
     * @param array<string, mixed> $authUser
     */
    private function storeMessage(
        array $ticket,
        int $id,
        string $agentName,
        string $message,
        bool $internal,
        string $visibility,
        bool $isDistributor,
        array $authUser
    ): void {
        $ticketModel = new Ticket($this->db);
        try {
            $messageId = $ticketModel->addMessage($id, 'AGENT', $agentName, $message, $internal, $visibility);
            if (
                !$internal
                && !$isDistributor
                && empty($ticket['assigned_to_user_id'])
                && empty($ticket['assigned_to'])
            ) {
                $uid = (int) ($authUser['id'] ?? 0);
                if ($uid > 0 && $ticketModel->claimForUser($id, $uid, $agentName)) {
                    (new TicketEvent($this->db))->record(
                        $id,
                        'claimed',
                        'claimed',
                        'agent',
                        $agentName,
                        Visibility::INTERNAL,
                        [
                            'key' => 'tickets.event.auto_claimed',
                            'name' => $agentName,
                            'to_user_id' => $uid,
                        ]
                    );
                }
            }
            (new TicketEvent($this->db))->record(
                $id,
                $internal ? 'internal_note' : 'message',
                $internal ? 'internal_note' : 'reply',
                $isDistributor ? 'distributor' : 'agent',
                $agentName,
                $visibility,
                [
                    'key' => $internal ? 'tickets.event.internal_note' : 'tickets.event.reply',
                    'name' => $agentName,
                ]
            );
            $locale = ($_COOKIE['pls_lang'] ?? 'pt-BR') === 'en-US' ? 'en-US' : 'pt-BR';
            domain_event('message.created', [
                'ticket' => $ticket,
                'message' => $message,
                'visibility' => $internal ? Visibility::INTERNAL : Visibility::EVERYONE,
                'locale' => $locale,
                'actor_email' => (string) ($authUser['email'] ?? ''),
                'message_id' => $messageId,
                'notify' => !$internal,
            ]);
        } catch (Throwable $e) {
            flash_set('errors', ['admin.error.save' => true]);
            $this->backToTicket($id, 'conversation');
        }
    }

    private function backToTicket(int $id, string $tab): never
    {
        redirect('/?route=admin/ticket&id=' . $id . '&tab=' . rawurlencode($this->ticketTab($tab)));
    }

    private function ticketTab(string $tab): string
    {
        return in_array($tab, ['conversation', 'details', 'attachments', 'activity', 'rma', 'participants'], true)
            ? $tab
            : 'conversation';
    }

    /**
     * @param list<array<string, mixed>> $attachments
     * @return list<array<string, mixed>>
     */
    private function decorateAttachments(array $attachments): array
    {
        $storage = new FileStorage((string) ($this->config['app']['root_path'] ?? dirname(__DIR__, 4)));
        $names = [];
        foreach ($attachments as &$file) {
            $userId = (int) ($file['uploaded_by_user_id'] ?? 0);
            if ($userId > 0 && !array_key_exists($userId, $names)) {
                $user = (new User($this->db))->findById($userId);
                $names[$userId] = is_array($user) ? (string) ($user['name'] ?? '') : '';
            }
            $file['sender_name'] = $userId > 0 ? (string) ($names[$userId] ?? '') : '';
            $path = $storage->resolveReadablePath(
                isset($file['storage_key']) ? (string) $file['storage_key'] : null,
                isset($file['file_path']) ? (string) $file['file_path'] : null
            );
            $file['byte_size'] = ($path !== null && is_file($path)) ? (int) filesize($path) : 0;
            $mime = strtolower((string) ($file['file_type'] ?? ''));
            $file['previewable'] = str_starts_with($mime, 'image/') || $mime === 'application/pdf';
        }
        unset($file);

        return $attachments;
    }

    /**
     * @return array{id: int, protocol: string}|null
     */
    private function linkedTicket(int $otherId, int $currentId): ?array
    {
        if ($otherId <= 0 || $otherId === $currentId) {
            return null;
        }
        $other = (new Ticket($this->db))->findById($otherId);
        if ($other === null || TicketStatus::codeOf($other) === TicketStatus::UNVERIFIED) {
            return null;
        }

        return ['id' => (int) $other['id'], 'protocol' => (string) $other['protocol']];
    }

    /**
     * @param list<array<string, mixed>> $messages
     * @param list<array<string, mixed>> $attachments
     * @param list<array<string, mixed>> $participants
     * @return list<int>
     */
    private function originIds(array $messages, array $attachments, array $participants): array
    {
        $ids = [];
        foreach ([$messages, $attachments, $participants] as $rows) {
            foreach ($rows as $row) {
                $origin = (int) ($row['origin_ticket_id'] ?? 0);
                if ($origin > 0) {
                    $ids[] = $origin;
                }
            }
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $authUser
     * @param array<string, mixed> $ticket
     */
    private function distributorCanViewTicket(array $authUser, int $ticketId, array $ticket): bool
    {
        $orgLinks = (new OrganizationUser($this->db))->listByUser((int) $authUser['id']);
        $orgIds = [];
        foreach ($orgLinks as $link) {
            if (($link['organization_type'] ?? '') === Organization::TYPE_DISTRIBUTOR) {
                $orgIds[] = (int) $link['organization_id'];
            }
        }
        if ($orgIds === []) {
            return false;
        }
        if (!empty($ticket['distributor_organization_id'])
            && in_array((int) $ticket['distributor_organization_id'], $orgIds, true)) {
            return true;
        }

        $participants = (new TicketParticipant($this->db))->listByTicket($ticketId);
        foreach ($participants as $p) {
            if (($p['participant_role'] ?? '') === 'distributor'
                && !empty($p['can_view'])
                && in_array((int) $p['organization_id'], $orgIds, true)) {
                return true;
            }
        }
        return false;
    }

    public function notifications(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $service = new NotificationService($this->db, $this->config);
        $statusFilter = trim((string) ($_GET['status'] ?? ''));
        $allowedStatus = ['pending', 'processing', 'sent', 'failed', 'cancelled', 'skipped'];
        if ($statusFilter !== '' && !in_array($statusFilter, $allowedStatus, true)) {
            $statusFilter = '';
        }
        $eventFilter = trim((string) ($_GET['event'] ?? ''));
        $dateFrom = trim((string) ($_GET['date_from'] ?? ''));
        $dateTo = trim((string) ($_GET['date_to'] ?? ''));
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $settings = $service->settings();
        $search = $service->search([
            'status' => $statusFilter !== '' ? $statusFilter : null,
            'event' => $eventFilter !== '' ? $eventFilter : null,
            'date_from' => $dateFrom !== '' ? $dateFrom : null,
            'date_to' => $dateTo !== '' ? $dateTo : null,
            'page' => $page,
            'per_page' => 40,
        ]);
        $rows = $search['rows'];
        $total = $search['total'];
        $perPage = $search['per_page'];
        $counts = $service->counts();
        $maskedHomo = $service->maskedHomologationRecipients();
        $locale = (string) ($this->config['app']['locale'] ?? 'pt-BR');
        $eventLabels = \App\Modules\Notifications\Services\EventLabels::map($locale);
        $newCount = (new Ticket($this->db))->countNew();
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);

        $pageTitle = 'Notificações | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin/notifications';
        $config = $this->config;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/Notifications/Views/notifications.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function saveNotificationSettings(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/notifications');
        }

        $service = new NotificationService($this->db, $this->config);
        $enabled = !empty($_POST['notifications_enabled']) ? '1' : '0';
        $homo = !empty($_POST['homologation_mode']) ? '1' : '0';
        $recipients = trim((string) ($_POST['homologation_recipients'] ?? ''));

        // Empty textarea keeps the current list (masked display).
        if ($recipients === '') {
            $recipients = (string) ($service->settings()['homologation_recipients'] ?? '');
        }

        if ($homo === '1') {
            $parts = preg_split('/[\s,;]+/', $recipients) ?: [];
            $valid = [];
            foreach ($parts as $p) {
                $email = strtolower(trim($p));
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $valid[] = $email;
                }
            }
            if ($valid === []) {
                flash_set('errors', ['admin.notifications.error_homo_recipients' => true]);
                redirect('/?route=admin/notifications');
            }
            $recipients = implode(', ', array_values(array_unique($valid)));
        }

        $service->saveSettings([
            'enabled' => $enabled,
            'homologation_mode' => $homo,
            'homologation_recipients' => $recipients,
        ], (int) ($authUser['id'] ?? 0));

        flash_set('admin_success', 'settings');
        redirect('/?route=admin/notifications');
    }

    public function resendNotification(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/notifications');
        }

        $service = new NotificationService($this->db, $this->config);
        $singleId = (int) ($_POST['outbox_id'] ?? 0);
        if ($singleId > 0) {
            $result = $service->manualResend($singleId);
            if (empty($result['ok'])) {
                flash_set('errors', ['admin.notifications.error_resend' => true]);
            } else {
                flash_set('admin_success', 'resend');
            }
            redirect('/?route=admin/notifications');
        }

        $ids = $_POST['outbox_ids'] ?? null;
        if (is_array($ids) && $ids !== []) {
            $batch = $service->manualResendBatch(array_map('intval', $ids));
            if ($batch['ok'] > 0) {
                flash_set('admin_success', 'resend');
            } else {
                flash_set('errors', ['admin.notifications.error_resend' => true]);
            }
            redirect('/?route=admin/notifications');
        }

        flash_set('errors', ['admin.notifications.error_resend' => true]);
        redirect('/?route=admin/notifications');
    }

    public function processNotificationQueue(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/notifications');
        }

        (new NotificationService($this->db, $this->config))->processPending(50);
        flash_set('admin_success', 'processed');
        redirect('/?route=admin/notifications');
    }

    /**
     * @return array{pending: int, failed: int, sent: int, skipped: int}
     */
    private function notificationCounts(): array
    {
        try {
            return (new NotificationService($this->db, $this->config))->counts();
        } catch (Throwable $e) {
            return ['pending' => 0, 'failed' => 0, 'sent' => 0, 'skipped' => 0];
        }
    }

    /**
     * @param list<array<string, mixed>> $staffUsers
     * @return list<string>
     */
    private function agentFilterOptions(array $staffUsers): array
    {
        $names = [];
        foreach ($staffUsers as $u) {
            $n = trim((string) ($u['name'] ?? ''));
            if ($n !== '') {
                $names[$n] = $n;
            }
        }
        foreach (Ticket::AGENTS as $legacy) {
            $names[$legacy] = $legacy;
        }
        return array_values($names);
    }
}
