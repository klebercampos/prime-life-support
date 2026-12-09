<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Kernel;
use App\Modules\Access\Services\MagicLinkService;
use App\Modules\Access\Services\ParticipantAccess;
use App\Modules\Access\Services\TokenFactory;
use App\Modules\Access\Services\UnverifiedPurge;
use App\Modules\Access\Services\VerificationService;
use App\Modules\Access\Repositories\EmailVerificationRepository;
use App\Modules\Tickets\Repositories\Ticket;
use App\Modules\Tickets\Services\TicketStatus;
use Tests\Support\IntegrationTestCase;

final class AccessWithoutAccountTest extends IntegrationTestCase
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->events = ['verify' => [], 'magic' => []];
        $kernel = Kernel::boot($this->root);
        $kernel->events->listen('ticket.verification_requested', function (array $payload): void {
            $this->events['verify'][] = $payload;
        });
        $kernel->events->listen('access.link_requested', function (array $payload): void {
            $this->events['magic'][] = $payload;
        });
    }

    public function testEmailVerificationLinkCodeAttemptsExpiryAndSingleUse(): void
    {
        $email = 'verify.ok@example.test';
        $ticket = $this->fixtures->createTicket($email, TicketStatus::UNVERIFIED);
        $verification = new VerificationService($this->db);
        $access = new ParticipantAccess($this->db);

        $colleague = 'colleague.pending@example.test';
        $verification->begin($ticket['id'], $email, 'QA Contact', [$colleague], 'pt-BR');
        $this->assertFalse($access->canOpen($ticket['id'], $email));
        $this->assertFalse($access->canOpen($ticket['id'], $colleague));

        $payload = $this->lastVerify($email);
        $code = (string) ($payload['code'] ?? '');
        $token = $this->tokenFromUrl((string) ($payload['access_url'] ?? ''));
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertGreaterThanOrEqual(43, strlen($token));

        // One-time link is scoped to the requester token (not latestOpen by ticket).
        $ok = $verification->confirmToken($token);
        $this->assertTrue($ok['ok']);
        $fresh = (new Ticket($this->db))->findById($ticket['id']);
        $this->assertSame(TicketStatus::OPEN, TicketStatus::codeOf($fresh ?? []));
        $this->assertFalse($access->canOpen($ticket['id'], $colleague), 'Pending colleague still blocked');
        $this->assertFalse($verification->confirmToken($token)['ok'], 'Token is single-use');

        $codeEmail = 'verify.code@example.test';
        $codeTicket = $this->fixtures->createTicket($codeEmail, TicketStatus::UNVERIFIED);
        $verification->begin($codeTicket['id'], $codeEmail, 'Code Only', [], 'pt-BR');
        $codePayload = $this->lastVerify($codeEmail);
        $codeOnly = (string) ($codePayload['code'] ?? '');
        $wrong = $codeOnly === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 4; $i++) {
            $this->assertFalse($verification->confirmCode($codeEmail, $wrong)['ok']);
        }
        $this->assertTrue($verification->confirmCode($codeEmail, $codeOnly)['ok']);
        $this->assertFalse($verification->confirmCode($codeEmail, $codeOnly)['ok'], 'Code is single-use');

        $burnEmail = 'verify.burn@example.test';
        $burnTicket = $this->fixtures->createTicket($burnEmail, TicketStatus::UNVERIFIED);
        $verification->begin($burnTicket['id'], $burnEmail, 'Burn', [], 'pt-BR');
        $burnPayload = $this->lastVerify($burnEmail);
        $burnCode = (string) ($burnPayload['code'] ?? '');
        $burnWrong = $burnCode === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $verification->confirmCode($burnEmail, $burnWrong);
        }
        $this->assertFalse($verification->confirmCode($burnEmail, $burnCode)['ok']);

        $expiredEmail = 'verify.expired@example.test';
        $expiredTicket = $this->fixtures->createTicket($expiredEmail, TicketStatus::UNVERIFIED);
        $participantId = $this->fixtures->addParticipant(
            $expiredTicket['id'],
            $expiredEmail,
            'pending',
            'requester'
        );
        $plain = TokenFactory::make();
        $codePlain = '424242';
        (new EmailVerificationRepository($this->db))->insert(
            $expiredTicket['id'],
            $participantId,
            $plain['hash'],
            hash('sha256', $codePlain),
            gmdate('Y-m-d H:i:s', time() - 60)
        );
        $this->assertFalse($verification->confirmToken($plain['plain'])['ok']);
        $this->assertFalse($verification->confirmCode($expiredEmail, $codePlain)['ok']);
    }

    public function testMagicLinkIdenticalResponseAndPlainSecretsStayOutOfLogs(): void
    {
        $magic = new MagicLinkService($this->db);
        $known = $magic->request('known.missing@example.test', null, '127.0.0.1');
        $unknown = $magic->request('totally.unknown@example.test', null, '127.0.0.1');
        $this->assertSame($known, $unknown);
        $this->assertSame('access.magic.sent', $known['message_key']);

        $email = 'secret.holder@example.test';
        $ticket = $this->fixtures->createTicket($email, TicketStatus::UNVERIFIED);
        (new VerificationService($this->db))->begin($ticket['id'], $email, 'Secret', [], 'pt-BR');
        $payload = $this->lastVerify($email);
        $code = (string) ($payload['code'] ?? '');
        $token = $this->tokenFromUrl((string) ($payload['access_url'] ?? ''));

        $logDir = $this->root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0770, true);
        }
        foreach (glob($logDir . DIRECTORY_SEPARATOR . '*.log') ?: [] as $file) {
            $contents = (string) file_get_contents($file);
            $this->assertStringNotContainsString($token, $contents);
            $this->assertStringNotContainsString($code, $contents);
            $this->assertStringNotContainsString((string) ($payload['access_url'] ?? '___'), $contents);
        }
    }

    public function testPurgeRemovesUnverifiedAndLogsCountsOnly(): void
    {
        $email = 'purge.me@example.test';
        $ticket = $this->fixtures->createTicket($email, TicketStatus::UNVERIFIED);
        $this->db->prepare(
            'UPDATE tickets SET created_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 72 HOUR) WHERE id = :id'
        )->execute(['id' => $ticket['id']]);

        $purge = new UnverifiedPurge($this->db, $this->root);
        $result = $purge->run();
        $this->assertGreaterThanOrEqual(1, $result['tickets']);

        $gone = (new Ticket($this->db))->findById($ticket['id']);
        $this->assertNull($gone);

        $log = $this->root . '/storage/logs/purge_unverified.log';
        $this->assertFileExists($log);
        $line = (string) file_get_contents($log);
        $this->assertStringContainsString('purged tickets=', $line);
        $this->assertStringNotContainsString($email, $line);
        $this->assertStringNotContainsString($ticket['protocol'], $line);
    }

    /**
     * @return array<string, mixed>
     */
    private function lastVerify(string $email): array
    {
        $found = null;
        foreach ($this->events['verify'] as $row) {
            if (strtolower((string) ($row['email'] ?? '')) === strtolower($email)) {
                $found = $row;
            }
        }
        $this->assertNotNull($found, 'verification event for ' . $email);

        return $found;
    }

    private function tokenFromUrl(string $url): string
    {
        $query = parse_url($url, PHP_URL_QUERY);
        if (!is_string($query)) {
            return '';
        }
        parse_str($query, $params);

        return (string) ($params['token'] ?? '');
    }
}
