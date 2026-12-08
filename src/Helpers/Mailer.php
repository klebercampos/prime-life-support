<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Mail transport: real SMTP when configured, PHP mail() fallback, else local log.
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
     * @param string|list<string> $to
     * @return array{ok: bool, mode: string, path?: string, error?: string}
     */
    public function send(string|array $to, string $subject, string $bodyHtml, string $bodyText = ''): array
    {
        $fromAddress = (string) ($this->mailConfig['from_address'] ?? 'support@primelifescience.com');
        $fromName = (string) ($this->mailConfig['from_name'] ?? 'Prime Life Science Support');
        $driver = strtolower(trim((string) ($this->mailConfig['driver'] ?? 'brevo')));
        $host = trim((string) ($this->mailConfig['host'] ?? ''));
        $forceLog = !empty($this->mailConfig['force_local_log']) || $driver === 'log';
        $toLabel = is_array($to) ? implode(', ', $to) : $to;

        if ($bodyText === '') {
            $bodyText = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $bodyHtml)));
        }

        // Never persist raw tokens/codes in local mail logs.
        $logSubject = function_exists('redact_secrets') ? redact_secrets($subject) : $subject;
        $logHtml = function_exists('redact_secrets') ? redact_secrets($bodyHtml) : $bodyHtml;
        $logText = function_exists('redact_secrets') ? redact_secrets($bodyText) : $bodyText;

        if ($forceLog || ($driver === 'smtp' && $host === '' && empty($this->mailConfig['password']))) {
            return $this->logLocally($toLabel, $logSubject, $logHtml, $logText, $fromAddress, $fromName);
        }

        if ($driver === 'brevo' && $host === '' && trim((string) ($this->mailConfig['password'] ?? '')) === '') {
            return $this->logLocally($toLabel, $logSubject, $logHtml, $logText, $fromAddress, $fromName);
        }

        $smtp = new SmtpTransport();
        $smtpResult = $smtp->send($this->mailConfig, $to, $subject, $bodyHtml, $bodyText);
        if (!empty($smtpResult['ok'])) {
            return $smtpResult;
        }

        // Optional legacy PHP mail() fallback (rarely useful on Windows/Laragon).
        if (!empty($this->mailConfig['allow_mail_fallback']) && is_string($to)) {
            $headers = [
                'MIME-Version: 1.0',
                'Content-type: text/html; charset=UTF-8',
                'From: ' . $this->encodeAddress($fromName, $fromAddress),
                'Reply-To: ' . trim((string) ($this->mailConfig['reply_to'] ?? $fromAddress)),
                'X-Mailer: Prime-Life-Support',
            ];
            $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $bodyHtml, implode("\r\n", $headers));
            if ($ok) {
                return ['ok' => true, 'mode' => 'mail'];
            }
        }

        $fallback = $this->logLocally($toLabel, $logSubject, $logHtml, $logText, $fromAddress, $fromName);
        $fallback['mode'] = 'log_fallback';
        $fallback['error'] = (string) ($smtpResult['error'] ?? 'smtp_failed');
        // For queue semantics: treat pure log_fallback after SMTP failure as failure
        // unless explicitly configured to accept local log as success.
        if (empty($this->mailConfig['accept_log_fallback_as_success'])) {
            return [
                'ok' => false,
                'mode' => 'log_fallback',
                'path' => $fallback['path'] ?? null,
                'error' => $fallback['error'],
            ];
        }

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
                'Confirmação de abertura de chamado',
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
     * Password reset e-mail. Caller must not log the raw token.
     *
     * @return array{ok: bool, mode: string, path?: string, error?: string}
     */
    public function sendPasswordReset(
        string $toEmail,
        string $name,
        string $resetUrl,
        string $locale = 'pt-BR'
    ): array {
        if ($locale === 'en-US') {
            $subject = 'Password reset — Prime Life Science Support';
            $bodyHtml = $this->buildHtml(
                'Password reset',
                [
                    'Hello ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',',
                    'We received a request to reset your team password.',
                    'Use the link below (single use, short expiry):',
                    '<a href="' . htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') . '">'
                    . htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') . '</a>',
                    'If you did not request this, ignore this message.',
                ]
            );
        } else {
            $subject = 'Redefinição de senha — Prime Life Science Support';
            $bodyHtml = $this->buildHtml(
                'Redefinição de senha',
                [
                    'Olá ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',',
                    'Recebemos um pedido para redefinir a senha da equipe.',
                    'Use o link abaixo (uso único, validade curta):',
                    '<a href="' . htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') . '">'
                    . htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') . '</a>',
                    'Se você não solicitou isso, ignore esta mensagem.',
                ]
            );
        }

        return $this->send($toEmail, $subject, $bodyHtml);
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
     * Shared HTML shell for templates (expanded in later etapas).
     *
     * @param list<string> $lines
     */
    public function buildHtml(string $title, array $lines): string
    {
        $companyName = htmlspecialchars((string) ($this->company['name'] ?? 'Prime Life Science Corp.'), ENT_QUOTES, 'UTF-8');
        $supportEmail = htmlspecialchars(
            (string) ($this->mailConfig['from_address'] ?? 'support@primelifescience.com'),
            ENT_QUOTES,
            'UTF-8'
        );
        $website = htmlspecialchars((string) ($this->company['website'] ?? 'www.primelifescience.com'), ENT_QUOTES, 'UTF-8');
        $parts = [];
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $parts[] = '<p style="margin:0 0 14px;font-size:15px;line-height:1.55;color:#292929;">' . $line . '</p>';
        }

        // Brand palette: navy #204289 · blue #2B6CF5 · magenta #BD0997 · soft #F4F7FD
        return '<!DOCTYPE html><html lang="pt-BR"><body style="margin:0;padding:0;background:#f4f7fd;font-family:\'Segoe UI\',Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f7fd;padding:28px 12px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="560" cellspacing="0" cellpadding="0" style="max-width:560px;width:100%;background:#ffffff;border:1px solid #d7e1f2;border-radius:12px;overflow:hidden;">'
            . '<tr><td style="background:linear-gradient(90deg,#204289 0%,#2b6cf5 70%,#bd0997 100%);padding:18px 24px;">'
            . '<div style="font-size:16px;font-weight:700;letter-spacing:-0.02em;color:#ffffff;">Prime Life Science</div>'
            . '<div style="font-size:12px;color:rgba(255,255,255,0.85);margin-top:4px;">Support &amp; RMA Portal</div>'
            . '</td></tr>'
            . '<tr><td style="padding:24px;">'
            . '<h1 style="margin:0 0 16px;font-size:18px;line-height:1.3;color:#204289;font-weight:700;">'
            . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>'
            . implode('', $parts)
            . '</td></tr>'
            . '<tr><td style="padding:16px 24px;background:#f4f7fd;border-top:1px solid #d7e1f2;">'
            . '<p style="margin:0;font-size:12px;line-height:1.5;color:#73748c;">'
            . $companyName . '<br>'
            . '<a href="mailto:' . $supportEmail . '" style="color:#2b6cf5;text-decoration:none;">' . $supportEmail . '</a>'
            . ' · <a href="https://' . $website . '" style="color:#2b6cf5;text-decoration:none;">' . $website . '</a>'
            . '</p></td></tr>'
            . '</table></td></tr></table></body></html>';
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

        $redact = static function (string $value): string {
            if (function_exists('redact_secrets')) {
                return redact_secrets($value);
            }
            return preg_replace('/([?&]token=)[^&\s]+/i', '$1[redacted]', $value) ?? $value;
        };

        $content = [
            'logged_at' => date('c'),
            'mode' => 'local_log',
            'from' => "{$fromName} <{$fromAddress}>",
            'to' => $to,
            'subject' => $redact($subject),
            'text' => $redact($bodyText),
            'html' => $redact($bodyHtml),
        ];

        file_put_contents($path, json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $index = $dir . DIRECTORY_SEPARATOR . 'mail.log';
        file_put_contents(
            $index,
            sprintf("[%s] TO=%s SUBJECT=%s FILE=%s\n", date('c'), $to, $redact($subject), basename($path)),
            FILE_APPEND
        );

        return ['ok' => true, 'mode' => 'local_log', 'path' => $path];
    }

    private function encodeAddress(string $name, string $email): string
    {
        return '=?UTF-8?B?' . base64_encode($name) . '?= <' . $email . '>';
    }
}
