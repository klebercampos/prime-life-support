<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Outbound mail transport.
 * Drivers (mail.driver / MAIL_DRIVER):
 * - smtp  — authenticated SMTP with STARTTLS/TLS
 * - brevo — Brevo HTTP API (api-key in MAIL_PASSWORD); kept for existing .env setups
 */
final class SmtpTransport
{
    /**
     * @param string|list<string> $to
     * @return array{ok: bool, mode: string, error?: string}
     */
    public function send(
        array $config,
        string|array $to,
        string $subject,
        string $bodyHtml,
        string $bodyText = ''
    ): array {
        $recipients = $this->normalizeRecipients($to);
        if ($recipients === []) {
            return ['ok' => false, 'mode' => 'none', 'error' => 'no_recipients'];
        }

        if ($bodyText === '') {
            $bodyText = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $bodyHtml)));
        }

        $driver = strtolower(trim((string) ($config['driver'] ?? '')));
        if ($driver === '') {
            // Host present without explicit driver → SMTP; otherwise Brevo (legacy API key setups).
            $driver = trim((string) ($config['host'] ?? '')) !== '' ? 'smtp' : 'brevo';
        }
        if ($driver === 'smtp') {
            return $this->sendSmtp($config, $recipients, $subject, $bodyHtml, $bodyText);
        }

        return $this->sendBrevo($config, $recipients, $subject, $bodyHtml, $bodyText);
    }

    /**
     * @param list<string> $recipients
     * @return array{ok: bool, mode: string, error?: string}
     */
    private function sendBrevo(
        array $config,
        array $recipients,
        string $subject,
        string $bodyHtml,
        string $bodyText
    ): array {
        $apiKey = trim((string) ($config['password'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'mode' => 'brevo_api', 'error' => 'BREVO_API_KEY (MAIL_PASSWORD) empty'];
        }

        $fromAddress = trim((string) ($config['from_address'] ?? 'support@primelifescience.com'));
        $fromName = trim((string) ($config['from_name'] ?? 'Prime Life Science Support'));
        $replyTo = trim((string) ($config['reply_to'] ?? ''));
        $timeout = (int) ($config['timeout'] ?? 15);

        $toPayload = [];
        foreach ($recipients as $email) {
            $toPayload[] = ['email' => $email];
        }

        $payload = [
            'sender' => ['name' => $fromName, 'email' => $fromAddress],
            'to' => $toPayload,
            'subject' => $subject,
            'htmlContent' => $bodyHtml,
            'textContent' => $bodyText,
        ];
        if ($replyTo !== '') {
            $payload['replyTo'] = ['email' => $replyTo];
        }

        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => [
                'accept: application/json',
                'content-type: application/json',
                'api-key: ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            return ['ok' => false, 'mode' => 'brevo_api', 'error' => 'Brevo cURL error: ' . $curlErr];
        }

        if ($httpCode >= 200 && $httpCode < 300) {
            return ['ok' => true, 'mode' => 'brevo_api'];
        }

        return ['ok' => false, 'mode' => 'brevo_api', 'error' => "Brevo HTTP {$httpCode}: " . trim((string) $response)];
    }

    /**
     * @param list<string> $recipients
     * @return array{ok: bool, mode: string, error?: string}
     */
    private function sendSmtp(
        array $config,
        array $recipients,
        string $subject,
        string $bodyHtml,
        string $bodyText
    ): array {
        $host = trim((string) ($config['host'] ?? ''));
        $port = (int) ($config['port'] ?? 587);
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');
        $encryption = strtolower(trim((string) ($config['encryption'] ?? 'tls')));
        $timeout = max(5, (int) ($config['timeout'] ?? 20));
        $fromAddress = trim((string) ($config['from_address'] ?? 'support@primelifescience.com'));
        $fromName = trim((string) ($config['from_name'] ?? 'Prime Life Science Support'));
        $replyTo = trim((string) ($config['reply_to'] ?? $fromAddress));

        if ($host === '') {
            return ['ok' => false, 'mode' => 'smtp', 'error' => 'MAIL_HOST empty'];
        }
        if ($username === '' || $password === '') {
            return ['ok' => false, 'mode' => 'smtp', 'error' => 'SMTP username/password required'];
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
        if ($fp === false) {
            return ['ok' => false, 'mode' => 'smtp', 'error' => "SMTP connect failed: {$errstr} ({$errno})"];
        }
        stream_set_timeout($fp, $timeout);

        try {
            $this->expect($fp, [220]);
            $this->command($fp, 'EHLO prime-support.local', [250]);

            if ($encryption === 'tls' || $encryption === 'starttls') {
                $this->command($fp, 'STARTTLS', [220]);
                $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                    $crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                }
                if (!@stream_socket_enable_crypto($fp, true, $crypto)) {
                    throw new \RuntimeException('STARTTLS negotiation failed');
                }
                $this->command($fp, 'EHLO prime-support.local', [250]);
            }

            $this->command($fp, 'AUTH LOGIN', [334]);
            $this->command($fp, base64_encode($username), [334]);
            $this->command($fp, base64_encode($password), [235]);

            $this->command($fp, 'MAIL FROM:<' . $fromAddress . '>', [250]);
            foreach ($recipients as $email) {
                $this->command($fp, 'RCPT TO:<' . $email . '>', [250, 251]);
            }

            $this->command($fp, 'DATA', [354]);
            $headers = [
                'Date: ' . gmdate('D, d M Y H:i:s O'),
                'From: ' . $this->encodeAddress($fromName, $fromAddress),
                'To: ' . implode(', ', $recipients),
                'Reply-To: ' . $replyTo,
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="pls-boundary"',
                'X-Mailer: Prime-Life-Support',
            ];
            $body = implode("\r\n", $headers) . "\r\n\r\n"
                . "--pls-boundary\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($bodyText))
                . "--pls-boundary\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($bodyHtml))
                . "--pls-boundary--\r\n";
            // Dot-stuffing
            $body = preg_replace('/^\./m', '..', $body) ?? $body;
            fwrite($fp, $body . "\r\n.\r\n");
            $this->expect($fp, [250]);
            $this->command($fp, 'QUIT', [221]);
        } catch (\Throwable $e) {
            fclose($fp);
            return ['ok' => false, 'mode' => 'smtp', 'error' => $e->getMessage()];
        }

        fclose($fp);
        return ['ok' => true, 'mode' => 'smtp'];
    }

    /**
     * @param resource $fp
     * @param list<int> $okCodes
     */
    private function command($fp, string $line, array $okCodes): void
    {
        fwrite($fp, $line . "\r\n");
        $this->expect($fp, $okCodes);
    }

    /**
     * @param resource $fp
     * @param list<int> $okCodes
     */
    private function expect($fp, array $okCodes): void
    {
        $response = '';
        while (($line = fgets($fp, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $okCodes, true)) {
            throw new \RuntimeException('SMTP unexpected reply: ' . trim($response));
        }
    }

    private function encodeAddress(string $name, string $email): string
    {
        return '=?UTF-8?B?' . base64_encode($name) . '?= <' . $email . '>';
    }

    /**
     * @param string|list<string> $to
     * @return list<string>
     */
    private function normalizeRecipients(string|array $to): array
    {
        $list = is_array($to) ? $to : [$to];
        $out = [];
        foreach ($list as $item) {
            $email = strtolower(trim((string) $item));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[] = $email;
            }
        }
        return array_values(array_unique($out));
    }
}
