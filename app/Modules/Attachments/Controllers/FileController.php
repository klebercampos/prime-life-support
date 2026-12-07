<?php

declare(strict_types=1);

namespace App\Modules\Attachments\Controllers;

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
        $this->send(false);
    }

    public function view(): void
    {
        $this->send(true);
    }

    private function send(bool $inline): void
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

        if ($this->auth->check() && $this->auth->hasRole([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_FINANCE])) {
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

        if (!$allowed && !Visibility::isInternal($visibility)) {
            $participantEmail = (new \App\Modules\Access\Services\ParticipantGate($this->db))->email();
            if ($participantEmail !== null
                && (new \App\Modules\Access\Services\ParticipantAccess($this->db))->canOpen($ticketId, $participantEmail)
            ) {
                $allowed = true;
            }
        }

        // Dedicated file_download tokens only — do not consume invite/ticket_access tokens here.
        if (!$allowed && $token !== '') {
            $tokenModel = new AccessToken($this->db);
            $row = $tokenModel->findValid($token, AccessToken::PURPOSE_FILE_DOWNLOAD, true);
            if ($row !== null
                && (int) ($row['attachment_id'] ?? 0) === $id
                && Visibility::canView($visibility, (string) ($row['viewer_role'] ?? 'end_customer'))
            ) {
                $allowed = true;
                $tokenModel->markUsed((int) $row['id']);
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
        $safeName = preg_replace('/[\r\n"\\\\]/', '_', $name) ?: 'download';

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        $disposition = $inline ? 'inline' : 'attachment';
        header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode($safeName) . '"');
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
