<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Helpers\Mailer;

/**
 * Standardized e-mail bodies for ticket notifications (ETAPA 3+).
 */
final class NotificationTemplates
{
    public function __construct(
        private readonly Mailer $mailer,
        private readonly array $company = [],
        private readonly string $appUrl = ''
    ) {
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function ticketOpenedConfirmation(array $ticket, string $locale = 'pt-BR'): array
    {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $company = (string) ($ticket['company_name'] ?? '');
        $contact = (string) ($ticket['contact_person'] ?? '');
        $product = (string) ($ticket['product_name'] ?? '');
        $status = (string) ($ticket['status'] ?? 'Aberto');
        $summary = $this->summary($ticket);

        if ($locale === 'en-US') {
            $subject = "Support ticket opened — {$protocol}";
            $lines = [
                "Hello {$contact},",
                'Your support request was registered successfully.',
                "<strong>Protocol:</strong> {$protocol}",
                "<strong>Company:</strong> {$company}",
                "<strong>Subject:</strong> " . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8'),
                "<strong>Product:</strong> {$product}",
                "<strong>Status:</strong> {$status}",
                'Keep this protocol to track your ticket on the customer portal.',
            ];
            $title = 'Support ticket confirmation';
        } else {
            $subject = "Chamado aberto — {$protocol}";
            $lines = [
                "Olá {$contact},",
                'Seu chamado de suporte foi registrado com sucesso.',
                "<strong>Protocolo:</strong> {$protocol}",
                "<strong>Empresa:</strong> {$company}",
                "<strong>Assunto:</strong> " . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8'),
                "<strong>Produto:</strong> {$product}",
                "<strong>Status:</strong> {$status}",
                'Guarde este protocolo para acompanhar o chamado no portal do cliente.',
            ];
            $title = 'Confirmação de abertura de chamado';
        }

        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags(str_replace('<br>', "\n", $html))];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function ticketOpenedInternal(array $ticket, string $locale = 'pt-BR'): array
    {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $company = (string) ($ticket['company_name'] ?? '');
        $openedAt = (string) ($ticket['created_at'] ?? date('Y-m-d H:i:s'));
        $summary = $this->summary($ticket);
        $link = $this->adminTicketUrl((int) ($ticket['id'] ?? 0));
        $channel = (string) ($ticket['opened_by_channel'] ?? '');

        if ($locale === 'en-US') {
            $subject = "New support ticket — {$protocol}";
            $lines = [
                'A new support ticket is available in the queue.',
                "<strong>Protocol:</strong> {$protocol}",
                "<strong>Company:</strong> {$company}",
                "<strong>Subject:</strong> " . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8'),
                "<strong>Opened at:</strong> {$openedAt}",
                $channel !== '' ? "<strong>Channel:</strong> {$channel}" : '',
                '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Open ticket in admin panel</a>',
            ];
            $title = 'New ticket available';
        } else {
            $subject = "Novo chamado disponível — {$protocol}";
            $lines = [
                'Um novo chamado está disponível na fila de atendimento.',
                "<strong>Protocolo:</strong> {$protocol}",
                "<strong>Empresa solicitante:</strong> {$company}",
                "<strong>Assunto:</strong> " . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8'),
                "<strong>Data de abertura:</strong> {$openedAt}",
                $channel !== '' ? "<strong>Canal:</strong> {$channel}" : '',
                '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Abrir chamado no painel</a>',
            ];
            $title = 'Novo chamado disponível para atendimento';
        }

        $lines = array_values(array_filter($lines, static fn ($l) => $l !== ''));
        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @param array<string, mixed> $assignee
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function ticketAssigned(
        array $ticket,
        array $assignee,
        string $locale = 'pt-BR',
        bool $claimed = false
    ): array {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $company = (string) ($ticket['company_name'] ?? '');
        $name = (string) ($assignee['name'] ?? '');
        $summary = $this->summary($ticket);
        $link = $this->adminTicketUrl((int) ($ticket['id'] ?? 0));

        if ($locale === 'en-US') {
            $subject = ($claimed ? 'You claimed ticket' : 'Ticket assigned to you') . " — {$protocol}";
            $lines = [
                "Hello {$name},",
                $claimed
                    ? "You successfully claimed support ticket <strong>{$protocol}</strong>."
                    : "Support ticket <strong>{$protocol}</strong> was assigned to you.",
                "<strong>Company:</strong> {$company}",
                "<strong>Subject:</strong> " . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8'),
                '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Open ticket</a>',
            ];
            $title = $claimed ? 'Ticket claimed' : 'Ticket assigned';
        } else {
            $subject = ($claimed ? 'Você assumiu o chamado' : 'Chamado atribuído a você') . " — {$protocol}";
            $lines = [
                "Olá {$name},",
                $claimed
                    ? "Você assumiu com sucesso o chamado <strong>{$protocol}</strong>."
                    : "O chamado <strong>{$protocol}</strong> foi atribuído a você.",
                "<strong>Empresa:</strong> {$company}",
                "<strong>Assunto:</strong> " . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8'),
                '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Abrir chamado</a>',
            ];
            $title = $claimed ? 'Chamado assumido' : 'Chamado atribuído ao usuário';
        }

        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function ticketInvite(
        array $ticket,
        string $accessUrl,
        string $viewerRole = 'end_customer',
        string $locale = 'pt-BR'
    ): array {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $contact = (string) ($ticket['contact_person'] ?? '');

        if ($locale === 'en-US') {
            $roleLabel = $viewerRole === 'distributor' ? 'distributor' : 'customer';
            $subject = "Ticket access invite — {$protocol}";
            $lines = [
                "Hello {$contact},",
                "You were invited to follow support ticket <strong>{$protocol}</strong> as {$roleLabel}.",
                'Use the private link below (do not share it):',
                '<a href="' . htmlspecialchars($accessUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($accessUrl, ENT_QUOTES, 'UTF-8') . '</a>',
                'This link is personal, expirable and revocable.',
            ];
            $title = 'Ticket access invite';
        } else {
            $roleLabel = $viewerRole === 'distributor' ? 'distribuidor' : 'cliente';
            $subject = "Convite de acesso ao chamado — {$protocol}";
            $lines = [
                "Olá {$contact},",
                "Você foi convidado(a) a acompanhar o chamado <strong>{$protocol}</strong> como {$roleLabel}.",
                'Use o link privado abaixo (não compartilhe):',
                '<a href="' . htmlspecialchars($accessUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($accessUrl, ENT_QUOTES, 'UTF-8') . '</a>',
                'Este link é pessoal, com validade e pode ser revogado.',
            ];
            $title = 'Convite de acesso ao chamado';
        }

        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function mergedTicket(string $sourceProtocol, string $targetProtocol, string $locale = 'pt-BR'): array
    {
        $sourceProtocol = htmlspecialchars($sourceProtocol, ENT_QUOTES, 'UTF-8');
        $targetProtocol = htmlspecialchars($targetProtocol, ENT_QUOTES, 'UTF-8');
        $track = rtrim($this->appUrl, '/') . '/?route=ticket/track';
        $link = '<a href="' . htmlspecialchars($track, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars($track, ENT_QUOTES, 'UTF-8') . '</a>';
        if ($locale === 'en-US') {
            $subject = "Follow request {$targetProtocol}";
            $lines = [
                "Request <strong>{$sourceProtocol}</strong> was combined into <strong>{$targetProtocol}</strong>.",
                "Use <strong>{$targetProtocol}</strong> to follow the conversation.",
                $link,
            ];
            $title = 'Request combined';
        } else {
            $subject = "Acompanhe o chamado {$targetProtocol}";
            $lines = [
                "O chamado <strong>{$sourceProtocol}</strong> foi reunido ao chamado <strong>{$targetProtocol}</strong>.",
                "Use o protocolo <strong>{$targetProtocol}</strong> para acompanhar.",
                $link,
            ];
            $title = 'Chamados reunidos';
        }
        $html = $this->mailer->buildHtml($title, $lines);

        return ['subject' => $subject, 'body_html' => $html, 'body_text' => trim(html_entity_decode(strip_tags($html)))];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function newMessage(array $ticket, string $preview, string $locale = 'pt-BR'): array
    {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $safe = htmlspecialchars(mb_substr(trim($preview), 0, 280), ENT_QUOTES, 'UTF-8');
        $fromFile = $this->loadFile('ticket_message', $locale, [
            'protocol' => $protocol,
            'preview' => mb_substr(trim($preview), 0, 280),
        ]);
        if ($fromFile !== null) {
            return $fromFile;
        }
        $link = $this->linksForTicket($ticket);

        if ($locale === 'en-US') {
            $subject = "New message on ticket {$protocol}";
            $lines = [
                "There is a new message on ticket <strong>{$protocol}</strong>.",
                "<em>{$safe}</em>",
                $link,
            ];
            $title = 'New message on ticket';
        } else {
            $subject = "Nova mensagem no chamado {$protocol}";
            $lines = [
                "Há uma nova mensagem no chamado <strong>{$protocol}</strong>.",
                "<em>{$safe}</em>",
                $link,
            ];
            $title = 'Nova mensagem no chamado';
        }

        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function statusChanged(
        array $ticket,
        string $from,
        string $to,
        string $locale = 'pt-BR'
    ): array {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $link = $this->linksForTicket($ticket);

        if ($locale === 'en-US') {
            $subject = "Status updated — {$protocol}";
            $lines = [
                "Ticket <strong>{$protocol}</strong> status changed.",
                '<strong>From:</strong> ' . htmlspecialchars($from, ENT_QUOTES, 'UTF-8'),
                '<strong>To:</strong> ' . htmlspecialchars($to, ENT_QUOTES, 'UTF-8'),
                $link,
            ];
            $title = 'Status change';
        } else {
            $subject = "Alteração de status — {$protocol}";
            $lines = [
                "O status do chamado <strong>{$protocol}</strong> foi alterado.",
                '<strong>De:</strong> ' . htmlspecialchars($from, ENT_QUOTES, 'UTF-8'),
                '<strong>Para:</strong> ' . htmlspecialchars($to, ENT_QUOTES, 'UTF-8'),
                $link,
            ];
            $title = 'Alteração de status';
        }

        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function informationRequested(array $ticket, string $locale = 'pt-BR'): array
    {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $link = $this->linksForTicket($ticket);

        if ($locale === 'en-US') {
            $subject = "Information requested — {$protocol}";
            $lines = [
                "Prime Life Science requested additional information on ticket <strong>{$protocol}</strong>.",
                'Please open the portal and reply with the requested details.',
                $link,
            ];
            $title = 'Information request';
        } else {
            $subject = "Solicitação de informação — {$protocol}";
            $lines = [
                "A Prime Life Science solicitou informações adicionais no chamado <strong>{$protocol}</strong>.",
                'Acesse o portal e responda com os detalhes solicitados.',
                $link,
            ];
            $title = 'Solicitação de informação';
        }

        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function attachmentAdded(array $ticket, string $fileName, string $locale = 'pt-BR'): array
    {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $safe = htmlspecialchars($fileName, ENT_QUOTES, 'UTF-8');
        $link = $this->linksForTicket($ticket);

        if ($locale === 'en-US') {
            $subject = "New attachment on ticket {$protocol}";
            $lines = [
                "A new attachment was added to ticket <strong>{$protocol}</strong>.",
                "<strong>File:</strong> {$safe}",
                $link,
            ];
            $title = 'Attachment added';
        } else {
            $subject = "Novo anexo no chamado {$protocol}";
            $lines = [
                "Um novo anexo foi incluído no chamado <strong>{$protocol}</strong>.",
                "<strong>Arquivo:</strong> {$safe}",
                $link,
            ];
            $title = 'Anexo incluído';
        }

        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @param array<string, mixed> $previousAssignee
     * @param array<string, mixed> $newAssignee
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function responsibilityTransferred(
        array $ticket,
        array $previousAssignee,
        array $newAssignee,
        string $locale = 'pt-BR'
    ): array {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $prev = htmlspecialchars((string) ($previousAssignee['name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $next = htmlspecialchars((string) ($newAssignee['name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $link = $this->adminTicketUrl((int) ($ticket['id'] ?? 0));

        if ($locale === 'en-US') {
            $subject = "Ticket reassigned — {$protocol}";
            $lines = [
                "Ticket <strong>{$protocol}</strong> was transferred.",
                "<strong>From:</strong> {$prev}",
                "<strong>To:</strong> {$next}",
                '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Open ticket</a>',
            ];
            $title = 'Responsibility transfer';
        } else {
            $subject = "Transferência de responsável — {$protocol}";
            $lines = [
                "O chamado <strong>{$protocol}</strong> teve o responsável transferido.",
                "<strong>De:</strong> {$prev}",
                "<strong>Para:</strong> {$next}",
                '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Abrir chamado</a>',
            ];
            $title = 'Transferência de responsável';
        }

        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function ticketClosed(array $ticket, string $locale = 'pt-BR'): array
    {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $by = (string) ($ticket['closed_by_name'] ?? '');
        $at = (string) ($ticket['closed_at'] ?? date('Y-m-d H:i:s'));
        $link = $this->linksForTicket($ticket);

        if ($locale === 'en-US') {
            $subject = "Ticket completed — {$protocol}";
            $lines = [
                "Support ticket <strong>{$protocol}</strong> was marked as completed.",
                $by !== '' ? '<strong>Closed by:</strong> ' . htmlspecialchars($by, ENT_QUOTES, 'UTF-8') : '',
                "<strong>Closed at:</strong> {$at}",
                $link,
            ];
            $title = 'Ticket completed';
        } else {
            $subject = "Chamado concluído — {$protocol}";
            $lines = [
                "O chamado <strong>{$protocol}</strong> foi concluído.",
                $by !== '' ? '<strong>Encerrado por:</strong> ' . htmlspecialchars($by, ENT_QUOTES, 'UTF-8') : '',
                "<strong>Data/hora:</strong> {$at}",
                $link,
            ];
            $title = 'Chamado concluído';
        }

        $lines = array_values(array_filter($lines, static fn ($l) => $l !== ''));
        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function ticketCancelled(array $ticket, string $locale = 'pt-BR'): array
    {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $by = (string) ($ticket['closed_by_name'] ?? '');
        $at = (string) ($ticket['closed_at'] ?? date('Y-m-d H:i:s'));
        $link = $this->linksForTicket($ticket);

        if ($locale === 'en-US') {
            $subject = "Ticket cancelled — {$protocol}";
            $lines = [
                "Support ticket <strong>{$protocol}</strong> was cancelled.",
                $by !== '' ? '<strong>Cancelled by:</strong> ' . htmlspecialchars($by, ENT_QUOTES, 'UTF-8') : '',
                "<strong>Cancelled at:</strong> {$at}",
                $link,
            ];
            $title = 'Ticket cancelled';
        } else {
            $subject = "Chamado cancelado — {$protocol}";
            $lines = [
                "O chamado <strong>{$protocol}</strong> foi cancelado.",
                $by !== '' ? '<strong>Cancelado por:</strong> ' . htmlspecialchars($by, ENT_QUOTES, 'UTF-8') : '',
                "<strong>Data/hora:</strong> {$at}",
                $link,
            ];
            $title = 'Chamado cancelado';
        }

        $lines = array_values(array_filter($lines, static fn ($l) => $l !== ''));
        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @param array<string, mixed> $rma
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function rmaIssued(array $ticket, array $rma, string $locale = 'pt-BR'): array
    {
        $file = $this->loadFile('rma_issued', $locale, [
            'protocol' => (string) ($ticket['protocol'] ?? ''),
            'rma_number' => (string) ($rma['rma_number'] ?? ''),
            'contact' => (string) ($ticket['contact_person'] ?? ''),
        ]);
        if ($file !== null) {
            return $file;
        }

        $protocol = (string) ($ticket['protocol'] ?? '');
        $number = (string) ($rma['rma_number'] ?? '');
        if ($locale === 'en-US') {
            $subject = "RMA {$number} issued — {$protocol}";
            $lines = [
                'An RMA document was issued for your support ticket <strong>' . htmlspecialchars($protocol, ENT_QUOTES, 'UTF-8') . '</strong>.',
                '<strong>RMA number:</strong> ' . htmlspecialchars($number, ENT_QUOTES, 'UTF-8'),
                'Download the PDF from the ticket portal when available.',
            ];
            $title = 'RMA issued';
        } else {
            $subject = "RMA {$number} emitido — {$protocol}";
            $lines = [
                'Foi emitido um RMA para o chamado <strong>' . htmlspecialchars($protocol, ENT_QUOTES, 'UTF-8') . '</strong>.',
                '<strong>Número do RMA:</strong> ' . htmlspecialchars($number, ENT_QUOTES, 'UTF-8'),
                'Baixe o PDF no portal do chamado quando disponível.',
            ];
            $title = 'RMA emitido';
        }
        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * @param array<string, mixed> $ticket
     * @param array<string, mixed> $rma
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function rmaStatusChanged(array $ticket, array $rma, string $locale = 'pt-BR'): array
    {
        $file = $this->loadFile('rma_status_changed', $locale, [
            'protocol' => (string) ($ticket['protocol'] ?? ''),
            'rma_number' => (string) ($rma['rma_number'] ?? ''),
            'status' => (string) ($rma['status'] ?? ''),
        ]);
        if ($file !== null) {
            return $file;
        }

        $protocol = (string) ($ticket['protocol'] ?? '');
        $number = (string) ($rma['rma_number'] ?? '');
        $status = (string) ($rma['status'] ?? '');
        if ($locale === 'en-US') {
            $subject = "RMA {$number} updated — {$protocol}";
            $lines = [
                'The RMA <strong>' . htmlspecialchars($number, ENT_QUOTES, 'UTF-8') . '</strong> status changed to <strong>'
                . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '</strong>.',
            ];
            $title = 'RMA status updated';
        } else {
            $subject = "RMA {$number} atualizado — {$protocol}";
            $lines = [
                'O status do RMA <strong>' . htmlspecialchars($number, ENT_QUOTES, 'UTF-8') . '</strong> mudou para <strong>'
                . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '</strong>.',
            ];
            $title = 'Status do RMA atualizado';
        }
        $html = $this->mailer->buildHtml($title, $lines);
        return ['subject' => $subject, 'body_html' => $html, 'body_text' => strip_tags($html)];
    }

    /**
     * Load a template file from templates/{locale}/{key}.php when present.
     *
     * @param array<string, scalar|null> $vars
     * @return array{subject: string, body_html: string, body_text: string}|null
     */
    public function loadFile(string $key, string $locale, array $vars = []): ?array
    {
        $locale = $locale === 'en-US' ? 'en-US' : 'pt-BR';
        $path = dirname(__DIR__) . '/templates/' . $locale . '/' . $key . '.php';
        if (!is_file($path)) {
            return null;
        }
        $mailer = $this->mailer;
        /** @var mixed $result */
        $result = require $path;
        if (!is_array($result) || !isset($result['subject'], $result['body_html'])) {
            return null;
        }
        $subject = (string) $result['subject'];
        $html = (string) $result['body_html'];
        foreach ($vars as $name => $value) {
            $raw = (string) $value;
            $safe = htmlspecialchars($raw, ENT_QUOTES, 'UTF-8');
            $subject = str_replace('{' . $name . '}', $raw, $subject);
            $html = str_replace('{' . $name . '}', $safe, $html);
        }
        return [
            'subject' => $subject,
            'body_html' => $html,
            'body_text' => (string) ($result['body_text'] ?? strip_tags($html)),
        ];
    }

    /**
     * @param array<string, mixed> $ticket
     */
    private function linksForTicket(array $ticket): string
    {
        $base = rtrim($this->appUrl, '/');
        $track = $base . '/?route=ticket/track';
        $admin = $this->adminTicketUrl((int) ($ticket['id'] ?? 0));
        return 'Portal: <a href="' . htmlspecialchars($track, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($track, ENT_QUOTES, 'UTF-8') . '</a>'
            . '<br>Admin: <a href="' . htmlspecialchars($admin, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($admin, ENT_QUOTES, 'UTF-8') . '</a>';
    }

    /**
     * @param array<string, mixed> $ticket
     */
    private function summary(array $ticket): string
    {
        $raw = trim((string) ($ticket['issue_description'] ?? ''));
        if ($raw === '') {
            $raw = (string) ($ticket['product_name'] ?? 'Support request');
        }
        if (mb_strlen($raw) > 120) {
            return mb_substr($raw, 0, 117) . '...';
        }
        return $raw;
    }

    private function adminTicketUrl(int $ticketId): string
    {
        $base = rtrim($this->appUrl, '/');
        if ($base === '') {
            $base = '';
        }
        return $base . '/?route=admin/ticket&id=' . $ticketId;
    }
}
