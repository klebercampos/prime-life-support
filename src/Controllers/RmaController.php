<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Rma;
use App\Models\Ticket;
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
        $authUser = $this->auth->requireLogin();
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
        $company = $this->config['company'] ?? [];
        $errors = flash_get('errors', []);
        $old = flash_get('old', []);

        $pageTitle = 'Gerar RMA | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/rma/create_rma.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
    }

    public function store(): void
    {
        $this->auth->requireLogin();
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

        $data = [
            'ticket_id' => $ticketId,
            'date_issued' => trim((string) ($_POST['date_issued'] ?? date('Y-m-d'))),
            'processed_by' => trim((string) ($_POST['processed_by'] ?? 'Kleber Campos')),
            'attention_to' => trim((string) ($_POST['attention_to'] ?? 'Decio Júnior')),
            'quantity' => max(1, (int) ($_POST['quantity'] ?? 1)),
            'po_number' => trim((string) ($_POST['po_number'] ?? '')),
            'reason_code' => (int) ($_POST['reason_code'] ?? 0),
            'action_required' => trim((string) ($_POST['action_required'] ?? 'Repair')),
            'comments' => trim((string) ($_POST['comments'] ?? '')),
            'item_returned' => trim((string) ($_POST['item_returned'] ?? 'No')),
            'date_received' => trim((string) ($_POST['date_received'] ?? '')),
            'credit_issued' => trim((string) ($_POST['credit_issued'] ?? 'No')),
            'credit_amount' => trim((string) ($_POST['credit_amount'] ?? '')),
            'transaction_number' => trim((string) ($_POST['transaction_number'] ?? '')),
        ];

        $errors = [];
        if (!isset(Rma::REASON_CODES[$data['reason_code']])) {
            $errors['rma.error.reason'] = true;
        }
        if (!in_array($data['action_required'], Rma::ACTIONS, true)) {
            $errors['rma.error.action'] = true;
        }
        if ($data['date_issued'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['date_issued'])) {
            $errors['rma.error.date'] = true;
        }
        if ($data['processed_by'] === '') {
            $errors['rma.error.processed_by'] = true;
        }

        if ($errors !== []) {
            flash_set('errors', $errors);
            flash_set('old', $data);
            redirect('/?route=rma/create&ticket_id=' . $ticketId);
        }

        $rmaModel = new Rma($this->db);

        try {
            $this->db->beginTransaction();

            $rmaNumber = $rmaModel->generateNumber();
            $rmaId = $rmaModel->create(array_merge($data, [
                'rma_number' => $rmaNumber,
            ]));

            // Align ticket workflow with RMA issuance
            if (($ticket['status'] ?? '') !== 'Aguardando Envio RMA' && ($ticket['status'] ?? '') !== 'Concluído') {
                $ticketModel->updateStatus($ticketId, 'Aguardando Envio RMA');
            }

            if (empty($ticket['assigned_to'])) {
                $ticketModel->assignTo($ticketId, $data['processed_by']);
            }

            $ticketModel->addMessage(
                $ticketId,
                'AGENT',
                $data['processed_by'],
                'RMA ' . $rmaNumber . ' issued. Action: ' . $data['action_required']
                . '. Reason code: ' . $data['reason_code'] . ' — ' . Rma::reasonLabel($data['reason_code']) . '.',
                true
            );

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            flash_set('errors', ['rma.error.save' => true]);
            flash_set('old', $data);
            redirect('/?route=rma/create&ticket_id=' . $ticketId);
        }

        redirect('/?route=rma/print&id=' . $rmaId);
    }

    public function print(): void
    {
        $authUser = $this->auth->requireLogin();
        $id = (int) ($_GET['id'] ?? 0);
        $rmaModel = new Rma($this->db);
        $rma = $id > 0 ? $rmaModel->findById($id) : null;

        if ($rma === null) {
            flash_set('errors', ['rma.error.not_found' => true]);
            redirect('/?route=admin');
        }

        $reasonCodes = Rma::REASON_CODES;
        $company = $this->config['company'] ?? [];
        $pageTitle = 'RMA ' . ($rma['rma_number'] ?? '') . ' | Prime Life Science';
        $currentPath = 'admin';
        $config = $this->config;
        $printMode = true;

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/rma/print_rma.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
    }
}
