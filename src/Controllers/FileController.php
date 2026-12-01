<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Helpers\FileStorage;
use App\Models\AccessToken;
use PDO;

final class FileController
{
    public function __construct(
        private readonly PDO $db,
        private readonly array $config,
        private readonly Auth $auth
    ) {
    }

    public function download(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $token = trim((string) ($_GET['token'] ?? ''));

        $stmt = $this->db->prepare('SELECT * FROM ticket_attachments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $attachment = $stmt->fetch();
        if ($attachment === false) {
            http_response_code(404);
            echo 'Not found';
            exit;
        }

        $ticketId = (int) $attachment['ticket_id'];
        $allowed = false;

        if ($this->auth->check() && $this->auth->hasRole([Auth::ROLE_ADMIN, Auth::ROLE_AGENT])) {
            $allowed = true;
        }

        // Client session granted after successful track lookup
        if (!$allowed && $this->hasTicketSessionAccess($ticketId)) {
            if (($attachment['visibility'] ?? 'ALL_PARTICIPANTS') !== 'PRIVATE_INTERNAL') {
                $allowed = true;
            }
        }

        if (!$allowed && $token !== '') {
            $tokenModel = new AccessToken($this->db);
            $row = $tokenModel->findValid($token);
            if ($row !== null) {
                $matchesAttachment = (int) ($row['attachment_id'] ?? 0) === $id
                    || ((int) ($row['ticket_id'] ?? 0) === $ticketId && ($row['purpose'] ?? '') === 'ticket_access');
                if ($matchesAttachment && ($attachment['visibility'] ?? 'ALL_PARTICIPANTS') !== 'PRIVATE_INTERNAL') {
                    $allowed = true;
                    $tokenModel->markUsed((int) $row['id']);
                }
            }
        }

        if (!$allowed) {
            http_response_code(403);
            echo 'Forbidden';
            exit;
        }

        $storage = new FileStorage((string) $this->config['app']['root_path']);
        $path = $storage->resolveReadablePath(
            $attachment['storage_key'] ?? null,
            $attachment['file_path'] ?? null
        );

        if ($path === null) {
            http_response_code(404);
            echo 'File missing';
            exit;
        }

        $mime = (string) ($attachment['file_type'] ?: 'application/octet-stream');
        $name = (string) $attachment['file_name'];

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    private function hasTicketSessionAccess(int $ticketId): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $access = $_SESSION['ticket_access'][$ticketId] ?? null;
        if (!is_array($access)) {
            return false;
        }
        $expires = (int) ($access['expires'] ?? 0);
        return $expires > time();
    }
}
