<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Helpers\Mailer;
use App\Helpers\Visibility;
use App\Models\AccessToken;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Rma;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketParticipant;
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
        $status = trim((string) ($_GET['status'] ?? 'all'));
        $search = trim((string) ($_GET['q'] ?? ''));

        if ($status !== 'all' && !in_array($status, Ticket::STATUSES, true)) {
            $status = 'all';
        }

        $tickets = $ticketModel->listFiltered(
            $status === 'all' ? null : $status,
            $search !== '' ? $search : null
        );
        $newCount = $ticketModel->countNew();
        $statuses = Ticket::STATUSES;
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);

        $pageTitle = 'Painel | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/admin/dashboard.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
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
        $statuses = Ticket::STATUSES;
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);
        $isDistributorPortal = true;

        $pageTitle = 'Portal Distribuidor | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/admin/dashboard.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
    }

    public function show(): void
    {
        $authUser = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_DISTRIBUTOR]);
        $id = (int) ($_GET['id'] ?? 0);
        $ticketModel = new Ticket($this->db);
        $ticket = $id > 0 ? $ticketModel->findById($id) : null;

        if ($ticket === null) {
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
        $statuses = Ticket::STATUSES;
        $agents = Ticket::AGENTS;
        $visibilityOptions = Visibility::ALL;
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);
        $newCount = $isDistributor ? 0 : $ticketModel->countNew();
        $isDistributorPortal = $isDistributor;

        $pageTitle = ($ticket['protocol'] ?? 'Ticket') . ' | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/admin/ticket_detail.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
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

        if ($ticketId <= 0 || $orgId <= 0 || !in_array($role, TicketParticipant::ROLES, true)) {
            flash_set('errors', ['org.error.participant_invalid' => true]);
            redirect('/?route=admin/ticket&id=' . $ticketId);
        }

        try {
            (new TicketParticipant($this->db))->add([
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
            (new TicketParticipant($this->db))->remove($participantId);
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
        (new Mailer(
            $this->config['mail'] ?? [],
            (string) $this->config['app']['root_path'],
            $this->config['company'] ?? []
        ))->sendTicketInvite($ticket, $email, $accessUrl, $viewerRole, $locale);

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
        $assignedTo = trim((string) ($_POST['assigned_to'] ?? ''));

        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findById($id);

        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        if (!in_array($status, Ticket::STATUSES, true)) {
            flash_set('errors', ['admin.error.status' => true]);
            redirect('/?route=admin/ticket&id=' . $id);
        }

        try {
            $prevStatus = (string) ($ticket['status'] ?? '');
            $ticketModel->updateStatus($id, $status);
            $ticketModel->assignTo($id, $assignedTo !== '' ? $assignedTo : null);
            (new TicketEvent($this->db))->record(
                $id,
                'status_changed',
                'Status: ' . $prevStatus . ' → ' . $status,
                'agent',
                (string) ($authUser['name'] ?? $assignedTo),
                Visibility::ALL_PARTICIPANTS,
                ['from' => $prevStatus, 'to' => $status, 'assigned_to' => $assignedTo]
            );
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
            if ($agentName === '' || !in_array($agentName, Ticket::AGENTS, true)) {
                $agentName = Ticket::AGENTS[0];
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
            $ticketModel->addMessage($id, 'AGENT', $agentName, $message, $isInternal, $visibility);

            if (!$isInternal && !$isDistributor && empty($ticket['assigned_to'])) {
                $ticketModel->assignTo($id, $agentName);
            }

            (new TicketEvent($this->db))->record(
                $id,
                $isInternal ? 'internal_note' : 'message',
                ($isInternal ? 'Internal note' : 'Reply') . ' by ' . $agentName,
                $isDistributor ? 'distributor' : 'agent',
                $agentName,
                $visibility
            );

            $this->notifyByVisibility($ticket, $message, $visibility);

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

    /**
     * @param array<string, mixed> $ticket
     */
    private function notifyByVisibility(array $ticket, string $message, string $visibility): void
    {
        if ($visibility === Visibility::PRIVATE_INTERNAL) {
            return;
        }

        $mailer = new Mailer(
            $this->config['mail'] ?? [],
            (string) $this->config['app']['root_path'],
            $this->config['company'] ?? []
        );
        $locale = ($_COOKIE['pls_lang'] ?? 'pt-BR') === 'en-US' ? 'en-US' : 'pt-BR';
        $customerEmail = strtolower(trim((string) ($ticket['email'] ?? '')));

        if (in_array($visibility, [Visibility::ALL_PARTICIPANTS, Visibility::END_CUSTOMER], true)
            && $customerEmail !== '') {
            $mailer->sendTicketMessageNotice($ticket, $customerEmail, $message, $locale);
        }

        // Distributor notices use active invite e-mails for that role
        if (in_array($visibility, [Visibility::ALL_PARTICIPANTS, Visibility::DISTRIBUTOR], true)) {
            $invites = (new AccessToken($this->db))->listByTicket((int) $ticket['id'], AccessToken::PURPOSE_INVITE);
            $sent = [];
            foreach ($invites as $invite) {
                if (!empty($invite['revoked_at'])) {
                    continue;
                }
                if (($invite['viewer_role'] ?? '') !== 'distributor') {
                    continue;
                }
                $to = strtolower(trim((string) ($invite['email'] ?? '')));
                if ($to === '' || isset($sent[$to])) {
                    continue;
                }
                $mailer->sendTicketMessageNotice($ticket, $to, $message, $locale);
                $sent[$to] = true;
            }
        }
    }
}
