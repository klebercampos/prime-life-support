<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Helpers\FileStorage;
use App\Helpers\Visibility;
use App\Models\AccessToken;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Ticket;
use App\Models\TicketParticipant;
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
        $visibility = (string) ($attachment['visibility'] ?? Visibility::ALL_PARTICIPANTS);
        $allowed = false;

        if ($this->auth->check() && $this->auth->hasRole([Auth::ROLE_ADMIN, Auth::ROLE_AGENT])) {
            $allowed = true;
        }

        if (!$allowed && $this->auth->check() && $this->auth->hasRole([Auth::ROLE_DISTRIBUTOR])) {
            if ($this->distributorCanAccessTicket($ticketId)
                && Visibility::canView($visibility, 'distributor')) {
                $allowed = true;
            }
        }

        // Client session granted after successful track lookup / invite
        if (!$allowed) {
            $viewer = ticket_access_viewer($ticketId);
            if ($viewer !== null && Visibility::canView($visibility, $viewer)) {
                $allowed = true;
            }
        }

        if (!$allowed && $token !== '') {
            $tokenModel = new AccessToken($this->db);
            $row = $tokenModel->findValid($token);
            if ($row !== null) {
                $matchesAttachment = (int) ($row['attachment_id'] ?? 0) === $id
                    || ((int) ($row['ticket_id'] ?? 0) === $ticketId
                        && in_array(($row['purpose'] ?? ''), ['ticket_access', 'invite'], true));
                $viewer = (string) ($row['viewer_role'] ?? 'end_customer');
                if ($matchesAttachment && Visibility::canView($visibility, $viewer)) {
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

    private function distributorCanAccessTicket(int $ticketId): bool
    {
        $user = $this->auth->user();
        if ($user === null) {
            return false;
        }
        $ticket = (new Ticket($this->db))->findById($ticketId);
        if ($ticket === null) {
            return false;
        }

        $orgLinks = (new OrganizationUser($this->db))->listByUser((int) $user['id']);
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
        foreach ((new TicketParticipant($this->db))->listByTicket($ticketId) as $p) {
            if (($p['participant_role'] ?? '') === 'distributor'
                && !empty($p['can_view'])
                && in_array((int) $p['organization_id'], $orgIds, true)) {
                return true;
            }
        }
        return false;
    }
}
