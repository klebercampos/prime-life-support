<?php

declare(strict_types=1);

namespace App\Helpers;

final class SmtpTransport
{
    public function send(
        array $config,
        string $to,
        string $subject,
        string $bodyHtml,
        string $bodyText = ''
    ): array {
        $apiKey = trim((string) ($config['password'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'mode' => 'brevo_api', 'error' => 'BREVO_API_KEY (MAIL_PASSWORD) empty'];
        }

        $fromAddress = trim((string) ($config['from_address'] ?? 'kleber.sqa@gmail.com'));
        $fromName = trim((string) ($config['from_name'] ?? 'Prime Life Science Support'));
        $replyTo = trim((string) ($config['reply_to'] ?? ''));
        $timeout = (int) ($config['timeout'] ?? 15);

        if ($bodyText === '') {
            $bodyText = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $bodyHtml)));
        }

        $payload = [
            'sender' => ['name' => $fromName, 'email' => $fromAddress],
            'to' => [['email' => $to]],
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
}