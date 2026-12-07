<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Controllers;

use App\Core\AuditLog;
use App\Helpers\Auth;
use App\Helpers\DashboardMetrics;
use App\Helpers\NotificationService;
use App\Helpers\Visibility;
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
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_DISTRIBUTOR]);

        if (($authUser['role'] ?? '') === Auth::ROLE_DISTRIBUTOR) {
            $this->distributorDashboard($authUser);
            return;
        }

        $ticketModel = new Ticket($this->db);
        $orgModel = new Organization($this->db);
        $filters = $this->parseDashboardFilters($_GET);

        $tickets = $ticketModel->listFiltered(
            $filters['status'] === 'all' ? null : $filters['status'],
            $filters['search'] !== '' ? $filters['search'] : null,
            $filters['advanced']
        );

        $metrics = (new DashboardMetrics($this->db))->summary($filters['stale_days']);
        $statusCounts = $ticketModel->countByStatus();
        $newCount = $ticketModel->countNew();
        $statuses = Ticket::STATUS_CODES;
        $staffUsers = (new User($this->db))->listStaff(true);
        $agents = $this->agentFilterOptions($staffUsers);
        $distributors = $orgModel->list(Organization::TYPE_DISTRIBUTOR, true);
        $endCustomers = $orgModel->list(Organization::TYPE_END_CUSTOMER, true);
        $status = $filters['status'];
        $search = $filters['search'];
        $queue = $filters['queue'];
        $distributorId = $filters['distributor_organization_id'];
        $customerOrgId = $filters['end_customer_organization_id'];
        $assignedTo = $filters['assigned_to'];
        $rmaNumber = $filters['rma_number'];
        $staleDays = $filters['stale_days'];
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);

        $pageTitle = 'Painel | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/Dashboard/Views/dashboard.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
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
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $filters = $this->parseDashboardFilters($_GET);
        $ticketModel = new Ticket($this->db);
        $tickets = $ticketModel->listFiltered(
            $filters['status'] === 'all' ? null : $filters['status'],
            $filters['search'] !== '' ? $filters['search'] : null,
            $filters['advanced']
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

    /**
     * @param array<string, mixed> $authUser
     */
    private function distributorDashboard(array $authUser): void
    {
        $orgLinks = (new OrganizationUser($this->db))->listByUser((int) $authUser['id']);
        $ticketModel = new Ticket($this->db);
        $tickets = [];
        foreach ($orgLinks as $link) {
            if (($link['organization_type'] ?? '') !== Organization::TYPE_DISTRIBUTOR) {
                continue;
            }
            foreach ($ticketModel->listForDistributorOrganization((int) $link['organization_id']) as $row) {
                $tickets[(int) $row['id']] = $row;
            }
        }
        $tickets = array_values($tickets);
        $newCount = 0;
        $statuses = Ticket::STATUS_CODES;
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);
        $isDistributorPortal = true;

        $pageTitle = 'Portal Distribuidor | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/Dashboard/Views/dashboard.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function show(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_DISTRIBUTOR]);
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

        $viewer = $isDistributor ? 'distributor' : 'prime';
        $allowed = Visibility::allowedForViewer($viewer);
        $messages = $ticketModel->getMessages(
            (int) $ticket['id'],
            !$isDistributor,
            $isDistributor ? $allowed : null
        );
        $attachments = $ticketModel->getAttachments(
            (int) $ticket['id'],
            $isDistributor ? $allowed : null
        );
        $events = (new TicketEvent($this->db))->listByTicket(
            (int) $ticket['id'],
            $isDistributor ? $allowed : null
        );
        $rmaRecords = (new Rma($this->db))->findByTicketId((int) $ticket['id']);
        $participants = (new TicketParticipant($this->db))->listByTicket((int) $ticket['id']);
        $organizations = $isDistributor ? [] : (new Organization($this->db))->list(null, true);
        $invites = $isDistributor
            ? []
            : (new AccessToken($this->db))->listByTicket((int) $ticket['id'], AccessToken::PURPOSE_INVITE);
        $participantRoles = TicketParticipant::ROLES;
        $statuses = Ticket::STATUS_CODES;
        $staffUsers = $isDistributor ? [] : (new User($this->db))->listStaff(true);
        $agents = $this->agentFilterOptions($staffUsers);
        $visibilityOptions = Visibility::ALL;
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);
        $newCount = $isDistributor ? 0 : $ticketModel->countNew();
        $isDistributorPortal = $isDistributor;
        $canClaim = !$isDistributor && empty($ticket['assigned_to_user_id']);

        $pageTitle = ($ticket['protocol'] ?? 'Ticket') . ' | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;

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
        redirect('/?route=admin/ticket&id=' . $ticketId);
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
        $viewerRole = trim((string) ($_POST['viewer_role'] ?? 'end_customer'));
        if (!in_array($viewerRole, ['end_customer', 'distributor'], true)) {
            $viewerRole = 'end_customer';
        }

        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findById($ticketId);
        if ($ticket === null || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash_set('errors', ['admin.error.invite' => true]);
            redirect('/?route=admin/ticket&id=' . $ticketId);
        }

        $participantRole = $viewerRole === 'distributor' ? 'distributor' : 'end_customer';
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
        redirect('/?route=admin/ticket&id=' . $ticketId);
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

        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findById($id);

        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        if (!TicketStatus::isKnown($status)) {
            flash_set('errors', ['admin.error.status' => true]);
            redirect('/?route=admin/ticket&id=' . $id);
        }
        $parsed = TicketStatus::interpret($status);
        $code = $parsed['code'];
        if (!in_array($code, TicketStatus::TEAM_CODES, true)) {
            flash_set('errors', ['admin.error.status' => true]);
            redirect('/?route=admin/ticket&id=' . $id);
        }
        if ($code === TicketStatus::CLOSED) {
            $closeReason = $closeReason !== '' ? $closeReason : ($parsed['close_reason'] ?? TicketStatus::COMPLETED);
            if (!in_array($closeReason, TicketStatus::CLOSE_REASONS, true)) {
                flash_set('errors', ['admin.error.status' => true]);
                redirect('/?route=admin/ticket&id=' . $id);
            }
        } else {
            $closeReason = null;
        }

        try {
            $prevCode = TicketStatus::codeOf($ticket);
            $prevReason = TicketStatus::reasonOf($ticket);
            if ($prevCode === $code && $prevReason === $closeReason) {
                flash_set('admin_success', 'status');
                redirect('/?route=admin/ticket&id=' . $id);
            }

            $ticketModel->updateStatus($id, $code, [
                'type' => 'agent',
                'name' => (string) ($authUser['name'] ?? ''),
                'close_reason' => $closeReason,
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

            flash_set('admin_success', 'status');
        } catch (Throwable $e) {
            flash_set('errors', ['admin.error.save' => true]);
        }

        redirect('/?route=admin/ticket&id=' . $id);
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
        $agentName = trim((string) ($_POST['agent_name'] ?? ''));
        $isInternal = !empty($_POST['is_internal']);
        $visibility = trim((string) ($_POST['visibility'] ?? Visibility::ALL_PARTICIPANTS));

        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findById($id);

        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $isDistributor = ($authUser['role'] ?? '') === Auth::ROLE_DISTRIBUTOR;
        if ($isDistributor) {
            if (!$this->distributorCanViewTicket($authUser, $id, $ticket)) {
                flash_set('errors', ['auth.error.forbidden' => true]);
                redirect('/?route=admin');
            }
            $isInternal = false;
            $visibility = Visibility::DISTRIBUTOR;
            $agentName = (string) ($authUser['name'] ?? 'Distributor');
        } else {
            if ($agentName === '') {
                $agentName = (string) ($authUser['name'] ?? Ticket::AGENTS[0]);
            }
            if ($isInternal) {
                $visibility = Visibility::PRIVATE_INTERNAL;
            } elseif (!in_array($visibility, Visibility::ALL, true)) {
                $visibility = Visibility::ALL_PARTICIPANTS;
            }
        }

        if ($message === '' || mb_strlen($message) < 3) {
            flash_set('errors', ['admin.error.message' => true]);
            redirect('/?route=admin/ticket&id=' . $id);
        }

        try {
            $messageId = $ticketModel->addMessage($id, 'AGENT', $agentName, $message, $isInternal, $visibility);

            if (
                !$isInternal
                && !$isDistributor
                && empty($ticket['assigned_to_user_id'])
                && empty($ticket['assigned_to'])
            ) {
                $uid = (int) ($authUser['id'] ?? 0);
                if ($uid > 0) {
                    $claimed = $ticketModel->claimForUser($id, $uid, (string) ($authUser['name'] ?? $agentName));
                    if ($claimed) {
                        (new TicketEvent($this->db))->record(
                            $id,
                            'claimed',
                            'Auto-claimed on first reply by ' . ($authUser['name'] ?? $agentName),
                            'agent',
                            (string) ($authUser['name'] ?? $agentName),
                            Visibility::PRIVATE_INTERNAL,
                            ['to_user_id' => $uid, 'source' => 'first_reply']
                        );
                    }
                } else {
                    $ticketModel->assignTo($id, $agentName);
                }
            }

            (new TicketEvent($this->db))->record(
                $id,
                $isInternal ? 'internal_note' : 'message',
                ($isInternal ? 'Internal note' : 'Reply') . ' by ' . $agentName,
                $isDistributor ? 'distributor' : 'agent',
                $agentName,
                $visibility
            );

            $locale = ($_COOKIE['pls_lang'] ?? 'pt-BR') === 'en-US' ? 'en-US' : 'pt-BR';
            domain_event('message.created', [
                'ticket' => $ticket,
                'message' => $message,
                'visibility' => $visibility,
                'locale' => $locale,
                'actor_email' => (string) ($authUser['email'] ?? ''),
                'message_id' => $messageId,
            ]);

            flash_set('admin_success', $isInternal ? 'note' : 'reply');
        } catch (Throwable $e) {
            flash_set('errors', ['admin.error.save' => true]);
        }

        redirect('/?route=admin/ticket&id=' . $id);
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
        if ($statusFilter !== '' && !in_array($statusFilter, ['pending', 'processing', 'sent', 'failed', 'cancelled'], true)) {
            $statusFilter = '';
        }

        $settings = $service->settings();
        $rows = $service->recent($statusFilter !== '' ? $statusFilter : null, 80);
        $counts = $this->notificationCounts();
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

        $enabled = !empty($_POST['notifications_enabled']) ? '1' : '0';
        $homo = !empty($_POST['homologation_mode']) ? '1' : '0';
        $recipients = trim((string) ($_POST['homologation_recipients'] ?? ''));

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

        (new AppSetting($this->db))->setMany([
            'notifications.enabled' => $enabled,
            'notifications.homologation_mode' => $homo,
            'notifications.homologation_recipients' => $recipients,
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

        $id = (int) ($_POST['outbox_id'] ?? 0);
        $result = (new NotificationService($this->db, $this->config))->manualResend($id);
        if (empty($result['ok'])) {
            flash_set('errors', ['admin.notifications.error_resend' => true]);
        } else {
            flash_set('admin_success', 'resend');
        }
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
     * @return array{pending: int, failed: int, sent: int}
     */
    private function notificationCounts(): array
    {
        try {
            $pending = (int) $this->db->query(
                "SELECT COUNT(*) FROM notification_outbox WHERE status = 'pending'"
            )->fetchColumn();
            $failed = (int) $this->db->query(
                "SELECT COUNT(*) FROM notification_outbox WHERE status = 'failed'"
            )->fetchColumn();
            $sent = (int) $this->db->query(
                "SELECT COUNT(*) FROM notification_outbox WHERE status = 'sent'"
            )->fetchColumn();
            return ['pending' => $pending, 'failed' => $failed, 'sent' => $sent];
        } catch (Throwable $e) {
            return ['pending' => 0, 'failed' => 0, 'sent' => 0];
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

    /**
     * @param array<string, mixed> $get
     * @return array{
     *   status: string,
     *   search: string,
     *   queue: string,
     *   distributor_organization_id: int,
     *   end_customer_organization_id: int,
     *   assigned_to: string,
     *   rma_number: string,
     *   stale_days: int,
     *   advanced: array<string, mixed>
     * }
     */
    private function parseDashboardFilters(array $get): array
    {
        $status = trim((string) ($get['status'] ?? 'all'));
        if ($status !== 'all' && !TicketStatus::isKnown($status)) {
            $status = 'all';
        }

        $queue = trim((string) ($get['queue'] ?? ''));
        if (!in_array($queue, ['', 'all', 'new', 'rma', 'stale'], true)) {
            $queue = '';
        }
        if ($queue === 'all') {
            $queue = '';
        }

        $staleDays = (int) ($get['stale_days'] ?? 7);
        if ($staleDays < 1) {
            $staleDays = 7;
        }

        $assignedTo = trim((string) ($get['assigned_to'] ?? 'all'));
        $distributorId = (int) ($get['distributor_id'] ?? 0);
        $customerOrgId = (int) ($get['customer_org_id'] ?? 0);
        $rmaNumber = trim((string) ($get['rma'] ?? ''));
        $search = trim((string) ($get['q'] ?? ''));

        return [
            'status' => $status,
            'search' => $search,
            'queue' => $queue,
            'distributor_organization_id' => $distributorId,
            'end_customer_organization_id' => $customerOrgId,
            'assigned_to' => $assignedTo,
            'rma_number' => $rmaNumber,
            'stale_days' => $staleDays,
            'advanced' => [
                'distributor_organization_id' => $distributorId > 0 ? $distributorId : null,
                'end_customer_organization_id' => $customerOrgId > 0 ? $customerOrgId : null,
                'assigned_to' => $assignedTo,
                'rma_number' => $rmaNumber !== '' ? $rmaNumber : null,
                'queue' => $queue !== '' ? $queue : null,
                'stale_days' => $queue === 'stale' ? $staleDays : null,
            ],
        ];
    }
}
