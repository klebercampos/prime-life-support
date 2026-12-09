<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Users\Services\UsersService;
use RuntimeException;
use Tests\Support\IntegrationTestCase;

final class RolesPermissionsTest extends IntegrationTestCase
{
    public function testCombinableRolesAndAdminImpliesFinance(): void
    {
        $ids = $this->fixtures->seedStaffAndOrg();
        $users = new UsersService($this->db);

        $this->assertTrue($users->hasRole($ids['admin_id'], 'admin'));
        $this->assertTrue($users->hasRole($ids['admin_id'], 'finance'));
        $this->assertTrue($users->hasRole($ids['finance_id'], 'finance'));
        $this->assertTrue($users->hasRole($ids['finance_id'], 'agent'));
        $this->assertFalse($users->hasRole($ids['agent_id'], 'finance'));

        $users->toggleFinance($ids['agent_id'], true, ['actor_id' => $ids['admin_id']]);
        $this->assertTrue($users->hasRole($ids['agent_id'], 'finance'));
        $roles = $users->rolesOf($ids['agent_id']);
        $this->assertContains('agent', $roles);
        $this->assertContains('finance', $roles);
    }

    public function testCannotRemoveLastAdmin(): void
    {
        $ids = $this->fixtures->seedStaffAndOrg();
        $users = new UsersService($this->db);
        $users->setStaffRoles($ids['admin_id'], ['admin'], ['actor_id' => $ids['admin_id']]);

        $this->expectException(RuntimeException::class);
        $users->setStaffRoles($ids['admin_id'], ['agent'], ['actor_id' => $ids['admin_id']]);
    }
}
