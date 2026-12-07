<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Repositories\LoginTokenRepository;
use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Tickets\Repositories\Ticket;
use PDO;

/**
 * Asks for a one-time link. The return value does not change when the e-mail or protocol is unknown.
 */
final class MagicLinkService
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array{message_key: string}
     */
    public function request(string $email, ?string $protocol, string $ip): array
    {
        $same = ['message_key' => 'access.magic.sent'];
        $email = strtolower(trim($email));
        $protocol = strtoupper(trim((string) $protocol));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $same;
        }

        $config = new AccessConfig();
        $limits = new AccessLimits($this->db, $config);
        if (!$limits->allowMagic($email, $ip)) {
            domain_event('access.link_requested', [
                'email' => $email,
                'locale' => $this->locale(),
            ]);

            return $same;
        }

        $ids = (new ParticipantsService($this->db))->activeTicketIds($email);
        domain_event('access.link_requested', $this->payload($email, $protocol, $ids, $config, $ip));

        return $same;
    }

    /**
     * @param list<int> $ids
     * @return array<string, mixed>
     */
    private function payload(string $email, string $protocol, array $ids, AccessConfig $config, string $ip): array
    {
        $locale = $this->locale();
        $base = [
            'email' => $email,
            'locale' => $locale,
        ];
        if ($ids === []) {
            return $base;
        }

        $ticketId = null;
        if ($protocol !== '') {
            $found = (new Ticket($this->db))->findByProtocol($protocol);
            if (is_array($found) && in_array((int) $found['id'], $ids, true)) {
                $ticketId = (int) $found['id'];
            }
        }

        $token = TokenFactory::make();
        (new LoginTokenRepository($this->db))->insert(
            'login',
            $email,
            $token['hash'],
            $ticketId,
            $config->magicTtl(),
            $ip
        );
        $base['access_url'] = AppLinks::enter($token['plain']);
        if ($ticketId !== null) {
            $base['ticket_id'] = $ticketId;
        }

        return $base;
    }

    private function locale(): string
    {
        $cookie = (string) ($_COOKIE['pls_lang'] ?? '');

        return $cookie === 'en-US' ? 'en-US' : 'pt-BR';
    }
}
