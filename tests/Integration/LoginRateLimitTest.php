<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Helpers\Auth;
use Tests\Support\Fixtures;
use Tests\Support\IntegrationTestCase;

final class LoginRateLimitTest extends IntegrationTestCase
{
    public function testLoginFailsGenericallyAndLocksAfterMaxAttempts(): void
    {
        $this->fixtures->seedStaffAndOrg();
        $config = require $this->root . '/config/config.php';
        $config['security']['login_max_attempts'] = 3;
        $config['security']['login_window_seconds'] = 900;
        $auth = new Auth($this->db, $config);

        $ip = '203.0.113.10';
        for ($i = 0; $i < 3; $i++) {
            $result = $auth->attempt(Fixtures::AGENT_EMAIL, 'Wrong-Password-!!!', $ip);
            $this->assertFalse($result['ok']);
            $this->assertSame('auth.error.invalid', $result['error']);
        }

        $limited = $auth->attempt(Fixtures::AGENT_EMAIL, Fixtures::AGENT_PASSWORD, $ip);
        $this->assertFalse($limited['ok']);
        $this->assertSame('auth.error.invalid', $limited['error']);

        $otherIp = $auth->attempt(Fixtures::AGENT_EMAIL, Fixtures::AGENT_PASSWORD, '203.0.113.11');
        // E-mail key is still limited independently of IP.
        $this->assertFalse($otherIp['ok']);
    }
}
