<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Repositories\EmailVerificationRepository;
use App\Modules\Attachments\Services\FileStorage;
use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Tickets\Repositories\Ticket;
use PDO;

/**
 * Deletes unverified tickets older than the configured retention, including files.
 * The log line has counts only.
 */
final class UnverifiedPurge
{
    public function __construct(
        private readonly PDO $db,
        private readonly string $rootPath
    ) {
    }

    /**
     * @return array{tickets: int, attachments: int}
     */
    public function run(): array
    {
        $hours = max(1, (new AccessConfig())->purgeHours());
        $tickets = new Ticket($this->db);
        $due = $tickets->unverifiedOlderThan($hours);
        $participants = new ParticipantsService($this->db);
        $sessions = new ParticipantSession($this->db);
        $verifications = new EmailVerificationRepository($this->db);
        $storage = new FileStorage($this->rootPath);
        $removedTickets = 0;
        $removedFiles = 0;

        foreach ($due as $row) {
            $ticketId = (int) $row['id'];
            foreach ($participants->emailsForTicket($ticketId) as $email) {
                $sessions->revokeEmail($email);
            }
            $verifications->deleteForTicket($ticketId);
            foreach ($tickets->getAttachments($ticketId) as $attachment) {
                if ($this->deleteFile($storage, $attachment)) {
                    $removedFiles++;
                }
            }
            $tickets->deleteById($ticketId);
            $tickets->deleteProductIfOrphan((int) $row['product_id']);
            $tickets->deleteCustomerIfOrphan((int) $row['customer_id']);
            $removedTickets++;
        }

        $this->writeLog($removedTickets, $removedFiles);

        return ['tickets' => $removedTickets, 'attachments' => $removedFiles];
    }

    /**
     * @param array<string, mixed> $attachment
     */
    private function deleteFile(FileStorage $storage, array $attachment): bool
    {
        $removed = false;
        $key = trim((string) ($attachment['storage_key'] ?? ''));
        if ($key !== '') {
            $path = $storage->absolutePath($key);
            if (is_file($path) && @unlink($path)) {
                $removed = true;
            }
        }
        $relative = str_replace(['\\', '..'], ['/', ''], (string) ($attachment['file_path'] ?? ''));
        $relative = ltrim($relative, '/');
        if ($relative !== '') {
            $public = $this->rootPath . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (is_file($public) && @unlink($public)) {
                $removed = true;
            }
        }

        return $removed;
    }

    private function writeLog(int $tickets, int $attachments): void
    {
        $dir = $this->rootPath . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        $line = gmdate('c') . ' purged tickets=' . $tickets . ' attachments=' . $attachments . PHP_EOL;
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'purge_unverified.log', $line, FILE_APPEND);
    }
}
