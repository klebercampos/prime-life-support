<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Simple mailer with SMTP when configured, otherwise local log fallback.
 */
final class Mailer
{
    public function __construct(
        private readonly array $mailConfig,
        private readonly string $rootPath,
        private readonly array $company = []
    ) {
    }

    /**
     * @return array{ok: bool, mode: string, path?: string, error?: string}
     */
    public function send(string $to, string $subject, string $bodyHtml, string $bodyText = ''): array
    {
        $fromAddress = (string) ($this->mailConfig['from_address'] ?? 'support@primelifescience.com');
        $fromName = (string) ($this->mailConfig['from_name'] ?? 'Prime Life Science Support');
        $host = trim((string) ($this->mailConfig['host'] ?? ''));

        if ($bodyText === '') {
            $bodyText = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $bodyHtml)));
        }

        if ($host === '') {
            return $this->logLocally($to, $subject, $bodyHtml, $bodyText, $fromAddress, $fromName);
        }

        // Lightweight SMTP via PHP mail() when host is set but no full SMTP library.
        // Prefer local log if mail() fails.
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=UTF-8',
            'From: ' . $this->encodeAddress($fromName, $fromAddress),
            'Reply-To: ' . $fromAddress,
            'X-Mailer: Prime-Life-Support',
        ];

        $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $bodyHtml, implode("\r\n", $headers));
        if ($ok) {
            return ['ok' => true, 'mode' => 'mail'];
        }

        $fallback = $this->logLocally($to, $subject, $bodyHtml, $bodyText, $fromAddress, $fromName);
        $fallback['mode'] = 'log_fallback';
        $fallback['error'] = 'mail() failed; stored in local log';
        return $fallback;
    }

    /**
     * Confirmation e-mail after ticket creation.
     *
     * @param array<string, mixed> $ticket
     * @return array{ok: bool, mode: string, path?: string, error?: string}
     */
    public function sendTicketConfirmation(array $ticket, string $locale = 'pt-BR'): array
    {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $company = (string) ($ticket['company_name'] ?? '');
        $contact = (string) ($ticket['contact_person'] ?? '');
        $email = (string) ($ticket['email'] ?? '');
        $product = (string) ($ticket['product_name'] ?? '');
        $status = (string) ($ticket['status'] ?? 'Aberto');

        if ($locale === 'en-US') {
            $subject = "Support ticket opened — {$protocol}";
            $bodyHtml = $this->buildHtml(
                'Support ticket confirmation',
                [
                    "Hello {$contact},",
                    "Your support request was registered successfully.",
                    "<strong>Protocol:</strong> {$protocol}",
                    "<strong>Company:</strong> {$company}",
                    "<strong>Product:</strong> {$product}",
                    "<strong>Status:</strong> {$status}",
                    'Keep this protocol to track your ticket on the customer portal.',
                ]
            );
        } else {
            $subject = "Chamado aberto — {$protocol}";
            $bodyHtml = $this->buildHtml(
                'Confirmação de chamado',
                [
                    "Olá {$contact},",
                    'Seu chamado de suporte foi registrado com sucesso.',
                    "<strong>Protocolo:</strong> {$protocol}",
                    "<strong>Empresa:</strong> {$company}",
                    "<strong>Produto:</strong> {$product}",
                    "<strong>Status:</strong> {$status}",
                    'Guarde este protocolo para acompanhar o chamado no portal do cliente.',
                ]
            );
        }

        return $this->send($email, $subject, $bodyHtml);
    }

    /**
     * Invite / access link e-mail (token-based tracking, no email in URL).
     *
     * @param array<string, mixed> $ticket
     * @return array{ok: bool, mode: string, path?: string, error?: string}
     */
    public function sendTicketInvite(
        array $ticket,
        string $toEmail,
        string $accessUrl,
        string $viewerRole = 'end_customer',
        string $locale = 'pt-BR'
    ): array {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $contact = (string) ($ticket['contact_person'] ?? $toEmail);

        if ($locale === 'en-US') {
            $roleLabel = $viewerRole === 'distributor' ? 'distributor' : 'customer';
            $subject = "Ticket access invite — {$protocol}";
            $bodyHtml = $this->buildHtml(
                'Ticket access invite',
                [
                    "Hello {$contact},",
                    "You were invited to follow support ticket <strong>{$protocol}</strong> as {$roleLabel}.",
                    'Use the private link below (do not share it):',
                    '<a href="' . htmlspecialchars($accessUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($accessUrl, ENT_QUOTES, 'UTF-8') . '</a>',
                    'This link is personal, expirable and revocable.',
                ]
            );
        } else {
            $roleLabel = $viewerRole === 'distributor' ? 'distribuidor' : 'cliente';
            $subject = "Convite de acesso ao chamado — {$protocol}";
            $bodyHtml = $this->buildHtml(
                'Convite de acesso ao chamado',
                [
                    "Olá {$contact},",
                    "Você foi convidado(a) a acompanhar o chamado <strong>{$protocol}</strong> como {$roleLabel}.",
                    'Use o link privado abaixo (não compartilhe):',
                    '<a href="' . htmlspecialchars($accessUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($accessUrl, ENT_QUOTES, 'UTF-8') . '</a>',
                    'Este link é pessoal, com validade e pode ser revogado.',
                ]
            );
        }

        return $this->send($toEmail, $subject, $bodyHtml);
    }

    /**
     * Notify a participant about a new visible message.
     *
     * @param array<string, mixed> $ticket
     * @return array{ok: bool, mode: string, path?: string, error?: string}
     */
    public function sendTicketMessageNotice(
        array $ticket,
        string $toEmail,
        string $messagePreview,
        string $locale = 'pt-BR'
    ): array {
        $protocol = (string) ($ticket['protocol'] ?? '');
        $preview = htmlspecialchars(mb_substr(trim($messagePreview), 0, 280), ENT_QUOTES, 'UTF-8');

        if ($locale === 'en-US') {
            $subject = "New update on ticket {$protocol}";
            $bodyHtml = $this->buildHtml(
                'Ticket update',
                [
                    "There is a new message on ticket <strong>{$protocol}</strong>.",
                    "<em>{$preview}</em>",
                    'Open the customer portal with your protocol or invite link to reply.',
                ]
            );
        } else {
            $subject = "Nova atualização no chamado {$protocol}";
            $bodyHtml = $this->buildHtml(
                'Atualização do chamado',
                [
                    "Há uma nova mensagem no chamado <strong>{$protocol}</strong>.",
                    "<em>{$preview}</em>",
                    'Acesse o portal com seu protocolo ou link de convite para responder.',
                ]
            );
        }

        return $this->send($toEmail, $subject, $bodyHtml);
    }

    /**
     * @param list<string> $lines
     */
    private function buildHtml(string $title, array $lines): string
    {
        $companyName = htmlspecialchars((string) ($this->company['name'] ?? 'Prime Life Science Corp.'), ENT_QUOTES, 'UTF-8');
        $parts = [];
        foreach ($lines as $line) {
            $parts[] = '<p style="margin:0 0 12px;font-size:15px;line-height:1.5;color:#0f172a;">' . $line . '</p>';
        }

        return '<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;background:#f8fafc;padding:24px;">'
            . '<div style="max-width:560px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;padding:24px;">'
            . '<h1 style="margin:0 0 16px;font-size:18px;color:#0f172a;">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>'
            . implode('', $parts)
            . '<hr style="border:none;border-top:1px solid #e2e8f0;margin:20px 0;">'
            . '<p style="margin:0;font-size:12px;color:#64748b;">' . $companyName . ' — support@primelifescience.com</p>'
            . '</div></body></html>';
    }

    /**
     * @return array{ok: bool, mode: string, path: string}
     */
    private function logLocally(
        string $to,
        string $subject,
        string $bodyHtml,
        string $bodyText,
        string $fromAddress,
        string $fromName
    ): array {
        $dir = $this->rootPath . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'mail_log';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $stamp = date('Ymd_His');
        $safeTo = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $to) ?: 'recipient';
        $path = $dir . DIRECTORY_SEPARATOR . "{$stamp}_{$safeTo}.eml.txt";

        $content = [
            'logged_at' => date('c'),
            'mode' => 'local_log',
            'from' => "{$fromName} <{$fromAddress}>",
            'to' => $to,
            'subject' => $subject,
            'text' => $bodyText,
            'html' => $bodyHtml,
        ];

        file_put_contents($path, json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $index = $dir . DIRECTORY_SEPARATOR . 'mail.log';
        file_put_contents(
            $index,
            sprintf("[%s] TO=%s SUBJECT=%s FILE=%s\n", date('c'), $to, $subject, basename($path)),
            FILE_APPEND
        );

        return ['ok' => true, 'mode' => 'local_log', 'path' => $path];
    }

    private function encodeAddress(string $name, string $email): string
    {
        return '=?UTF-8?B?' . base64_encode($name) . '?= <' . $email . '>';
    }
}
