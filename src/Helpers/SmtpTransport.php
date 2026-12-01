<?php

declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;

/**
 * Minimal SMTP client (AUTH LOGIN + TLS/SSL) without external libraries.
 */
final class SmtpTransport
{
    /**
     * @param array{
     *   host?: string,
     *   port?: int,
     *   username?: string,
     *   password?: string,
     *   encryption?: string,
     *   from_address?: string,
     *   from_name?: string,
     *   reply_to?: string,
     *   timeout?: int
     * } $config
     * @return array{ok: bool, mode: string, error?: string}
     */
    public function send(
        array $config,
        string $to,
        string $subject,
        string $bodyHtml,
        string $bodyText = ''
    ): array {
        $host = trim((string) ($config['host'] ?? ''));
        if ($host === '') {
            return ['ok' => false, 'mode' => 'smtp', 'error' => 'MAIL_HOST empty'];
        }

        $port = (int) ($config['port'] ?? 587);
        $encryption = strtolower(trim((string) ($config['encryption'] ?? 'tls')));
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');
        $fromAddress = (string) ($config['from_address'] ?? 'support@primelifescience.com');
        $fromName = (string) ($config['from_name'] ?? 'Prime Life Science Support');
        $replyTo = trim((string) ($config['reply_to'] ?? ''));
        if ($replyTo === '') {
            $replyTo = $fromAddress;
        }
        $timeout = (int) ($config['timeout'] ?? 20);

        if ($bodyText === '') {
            $bodyText = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $bodyHtml)));
        }

        $socket = null;
        try {
            $remote = ($encryption === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
            $socket = @stream_socket_client(
                $remote,
                $errno,
                $errstr,
                $timeout,
                STREAM_CLIENT_CONNECT
            );
            if ($socket === false) {
                throw new RuntimeException("SMTP connect failed: {$errstr} ({$errno})");
            }

            stream_set_timeout($socket, $timeout);
            $this->expect($socket, [220]);

            $ehloHost = 'prime-support.local';
            $this->command($socket, 'EHLO ' . $ehloHost, [250]);

            if ($encryption === 'tls') {
                $this->command($socket, 'STARTTLS', [220]);
                $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                    $crypto = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                }
                if (!@stream_socket_enable_crypto($socket, true, $crypto)) {
                    throw new RuntimeException('SMTP STARTTLS negotiation failed');
                }
                $this->command($socket, 'EHLO ' . $ehloHost, [250]);
            }

            if ($username !== '') {
                $this->command($socket, 'AUTH LOGIN', [334]);
                $this->command($socket, base64_encode($username), [334]);
                $this->command($socket, base64_encode($password), [235]);
            }

            $this->command($socket, 'MAIL FROM:<' . $fromAddress . '>', [250]);
            $this->command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            $this->command($socket, 'DATA', [354]);

            $boundary = 'pls_' . bin2hex(random_bytes(8));
            $headers = [
                'Date: ' . date('r'),
                'From: ' . $this->encodeAddress($fromName, $fromAddress),
                'To: <' . $to . '>',
                'Reply-To: ' . $replyTo,
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
                'X-Mailer: Prime-Life-Support',
            ];

            $data = implode("\r\n", $headers) . "\r\n\r\n"
                . '--' . $boundary . "\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($bodyText)) . "\r\n"
                . '--' . $boundary . "\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($bodyHtml)) . "\r\n"
                . '--' . $boundary . "--\r\n"
                . ".\r\n";

            fwrite($socket, $this->dotStuff($data));
            $this->expect($socket, [250]);
            $this->command($socket, 'QUIT', [221]);

            return ['ok' => true, 'mode' => 'smtp'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'mode' => 'smtp', 'error' => $e->getMessage()];
        } finally {
            if (is_resource($socket)) {
                fclose($socket);
            }
        }
    }

    /**
     * @param resource $socket
     * @param list<int> $okCodes
     */
    private function command($socket, string $command, array $okCodes): string
    {
        fwrite($socket, $command . "\r\n");
        return $this->expect($socket, $okCodes);
    }

    /**
     * @param resource $socket
     * @param list<int> $okCodes
     */
    private function expect($socket, array $okCodes): string
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }

        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $okCodes, true)) {
            throw new RuntimeException('SMTP unexpected response: ' . trim($response));
        }

        return $response;
    }

    private function encodeAddress(string $name, string $email): string
    {
        return '=?UTF-8?B?' . base64_encode($name) . '?= <' . $email . '>';
    }

    private function dotStuff(string $data): string
    {
        // RFC 5321: lines starting with '.' must be stuffed
        return preg_replace('/^\./m', '..', $data) ?? $data;
    }
}
