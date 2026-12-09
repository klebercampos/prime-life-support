<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Kernel;
use App\Core\Settings;
use PDO;
use PHPUnit\Framework\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    protected PDO $db;

    protected Fixtures $fixtures;

    protected string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = TestDatabase::root();
        $this->db = TestDatabase::pdo();
        TestDatabase::resetData();
        Settings::setConnection($this->db);
        $this->fixtures = new Fixtures($this->db);
        Kernel::reset();
        Kernel::boot($this->root);
    }
}
