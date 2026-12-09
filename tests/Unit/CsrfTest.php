<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_save_path(sys_get_temp_dir());
            session_start();
        }
        $_SESSION = [];
    }

    public function testValidTokenPasses(): void
    {
        $token = csrf_token();
        $this->assertNotSame('', $token);
        $this->assertTrue(csrf_verify($token));
    }

    public function testInvalidAndMissingTokensFail(): void
    {
        csrf_token();
        $this->assertFalse(csrf_verify('not-the-token'));
        $this->assertFalse(csrf_verify(null));
        $this->assertFalse(csrf_verify(''));
    }

    public function testTokenIsStableWithinSession(): void
    {
        $first = csrf_token();
        $second = csrf_token();
        $this->assertSame($first, $second);
    }
}
