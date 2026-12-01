<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Rma;
use App\Models\Ticket;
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
        $authUser = $this->auth->requireLogin();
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

    public function show(): void
    {
        $authUser = $this->auth->requireLogin();
        $id = (int) ($_GET['id'] ?? 0);
        $ticketModel = new Ticket($this->db);
        $ticket = $id > 0 ? $ticketModel->findById($id) : null;

        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        // Viewing a ticket clears the "Novo" alert
        if (empty($ticket['is_notified'])) {
            $ticketModel->markNotified((int) $ticket['id']);
            $ticket['is_notified'] = 1;
        }

        $messages = $ticketModel->getMessages((int) $ticket['id'], true);
        $attachments = $ticketModel->getAttachments((int) $ticket['id']);
        $rmaRecords = (new Rma($this->db))->findByTicketId((int) $ticket['id']);
        $statuses = Ticket::STATUSES;
        $agents = Ticket::AGENTS;
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);
        $newCount = $ticketModel->countNew();

        $pageTitle = ($ticket['protocol'] ?? 'Ticket') . ' | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/admin/ticket_detail.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
    }

    public function updateStatus(): void
    {
        $this->auth->requireLogin();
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
            $ticketModel->updateStatus($id, $status);
            $ticketModel->assignTo($id, $assignedTo !== '' ? $assignedTo : null);
            flash_set('admin_success', 'status');
        } catch (Throwable $e) {
            flash_set('errors', ['admin.error.save' => true]);
        }

        redirect('/?route=admin/ticket&id=' . $id);
    }

    public function reply(): void
    {
        $this->auth->requireLogin();
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin');
        }

        $id = (int) ($_POST['ticket_id'] ?? 0);
        $message = trim((string) ($_POST['message'] ?? ''));
        $agentName = trim((string) ($_POST['agent_name'] ?? ''));
        $isInternal = !empty($_POST['is_internal']);

        $ticketModel = new Ticket($this->db);
        $ticket = $ticketModel->findById($id);

        if ($ticket === null) {
            flash_set('errors', ['admin.error.not_found' => true]);
            redirect('/?route=admin');
        }

        if ($agentName === '' || !in_array($agentName, Ticket::AGENTS, true)) {
            $agentName = Ticket::AGENTS[0];
        }

        if ($message === '' || mb_strlen($message) < 3) {
            flash_set('errors', ['admin.error.message' => true]);
            redirect('/?route=admin/ticket&id=' . $id);
        }

        try {
            $ticketModel->addMessage($id, 'AGENT', $agentName, $message, $isInternal);

            if (!$isInternal && empty($ticket['assigned_to'])) {
                $ticketModel->assignTo($id, $agentName);
            }

            flash_set('admin_success', $isInternal ? 'note' : 'reply');
        } catch (Throwable $e) {
            flash_set('errors', ['admin.error.save' => true]);
        }

        redirect('/?route=admin/ticket&id=' . $id);
    }
}
