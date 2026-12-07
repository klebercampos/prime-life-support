<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use PDO;

/**
 * Middleware for the participant session. Staff auth_user is never consulted here.
 */
final class ParticipantGate
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function email(): ?string
    {
        return (new ParticipantSession($this->db))->email();
    }

    public function requireEmail(): ?string
    {
        $email = $this->email();
        if ($email === null) {
            redirect('/?route=access/link');
        }

        return $email;
    }
}
