<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Repositories\ParticipantSessionRepository;
use PDO;

/**
 * Participant session, stored apart from the staff auth_user key.
 * Removing a participant revokes every session for that e-mail.
 */
final class ParticipantSession
{
    public const SESSION_KEY = 'participant_session';

    private ParticipantSessionRepository $sessions;

    public function __construct(
        private readonly PDO $db,
        private readonly ?AccessConfig $config = null
    ) {
        $this->sessions = new ParticipantSessionRepository($db);
    }

    public function start(string $email): void
    {
        $this->ensureStarted();
        $plain = bin2hex(random_bytes(32));
        $id = $this->sessions->insert(
            $email,
            hash('sha256', $plain),
            ($this->config ?? new AccessConfig())->sessionTtl()
        );
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        $_SESSION[self::SESSION_KEY] = [
            'id' => $id,
            'secret' => $plain,
        ];
    }

    public function email(): ?string
    {
        $this->ensureStarted();
        $bag = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($bag) || empty($bag['secret']) || empty($bag['id'])) {
            return null;
        }
        $row = $this->sessions->findOpen((int) $bag['id']);
        if ($row === null) {
            return null;
        }
        $known = hash('sha256', (string) $bag['secret']);
        if (!hash_equals((string) $row['session_hash'], $known)) {
            return null;
        }

        return strtolower((string) $row['email']);
    }

    public function revokeEmail(string $email): void
    {
        $this->sessions->revokeEmail($email);
        $current = $this->email();
        if ($current !== null && $current === strtolower(trim($email))) {
            unset($_SESSION[self::SESSION_KEY]);
        }
    }

    public function end(): void
    {
        $this->ensureStarted();
        unset($_SESSION[self::SESSION_KEY]);
    }

    private function ensureStarted(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            session_start();
        }
    }
}
