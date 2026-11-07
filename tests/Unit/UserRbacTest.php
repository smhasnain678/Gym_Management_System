<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_role_helper_methods(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $trainer = User::factory()->create(['role' => 'trainer']);
        $receptionist = User::factory()->create(['role' => 'receptionist']);
        $member = User::factory()->create(['role' => 'member']);

        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($admin->isTrainer());
        $this->assertFalse($admin->isReceptionist());
        $this->assertFalse($admin->isMember());

        $this->assertTrue($trainer->isTrainer());
        $this->assertFalse($trainer->isAdmin());

        $this->assertTrue($receptionist->isReceptionist());
        $this->assertFalse($receptionist->isAdmin());

        $this->assertTrue($member->isMember());
        $this->assertFalse($member->isAdmin());
    }

    public function test_admin_bypasses_all_permission_checks(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->assertTrue($admin->hasPermission('expenses.view'));
        $this->assertTrue($admin->hasPermission('reports.view'));
        $this->assertTrue($admin->hasPermission('settings.view'));
        $this->assertTrue($admin->hasPermission('members.delete'));
        $this->assertTrue($admin->hasPermission('any.arbitrary.permission'));
    }

    public function test_inactive_user_has_no_permissions(): void
    {
        $inactiveAdmin = User::factory()->create(['role' => 'admin', 'is_active' => false]);
        $this->assertFalse($inactiveAdmin->hasPermission('expenses.view'));

        $inactiveTrainer = User::factory()->create(['role' => 'trainer', 'is_active' => false]);
        $this->assertFalse($inactiveTrainer->hasPermission('workouts.manage'));
    }

    public function test_non_admin_cannot_access_admin_invariants(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);

        $this->assertFalse($trainer->hasPermission('expenses.view'));
        $this->assertFalse($trainer->hasPermission('reports.revenue'));
        $this->assertFalse($trainer->hasPermission('settings.edit'));
        $this->assertFalse($trainer->hasPermission('users.create'));
        $this->assertFalse($trainer->hasPermission('backup.download'));
        $this->assertFalse($trainer->hasPermission('activity_logs.view'));
        $this->assertFalse($trainer->hasPermission('members.delete'));

        $this->assertFalse($receptionist->hasPermission('expenses.view'));
        $this->assertFalse($receptionist->hasPermission('reports.revenue'));
        $this->assertFalse($receptionist->hasPermission('members.delete'));
    }

    public function test_role_ceiling_enforcement_and_user_grants(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);

        // workouts.manage is inside trainer ceiling, but not granted yet
        $this->assertFalse($trainer->hasPermission('workouts.manage'));

        // Grant permission within ceiling
        $trainer->givePermission('workouts.manage');
        $this->assertTrue($trainer->fresh()->hasPermission('workouts.manage'));

        // fees.collect is NOT in trainer ceiling
        $this->assertFalse($trainer->hasPermission('fees.collect'));

        // Even if fees.collect is manually inserted into user_permissions table,
        // ceiling check denies it (deny overrides allow)
        UserPermission::create([
            'user_id' => $trainer->id,
            'permission' => 'fees.collect',
        ]);
        $this->assertFalse($trainer->fresh()->hasPermission('fees.collect'));
    }

    public function test_receptionist_ceiling_and_grants(): void
    {
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);

        $this->assertFalse($receptionist->hasPermission('fees.collect'));

        $receptionist->givePermission('fees.collect');
        $this->assertTrue($receptionist->fresh()->hasPermission('fees.collect'));

        // workouts.manage is NOT in receptionist ceiling
        UserPermission::create([
            'user_id' => $receptionist->id,
            'permission' => 'workouts.manage',
        ]);
        $this->assertFalse($receptionist->fresh()->hasPermission('workouts.manage'));
    }

    public function test_member_role_has_empty_ceiling(): void
    {
        $member = User::factory()->create(['role' => 'member', 'is_active' => true]);

        $this->assertFalse($member->hasPermission('members.view'));
        $this->assertFalse($member->hasPermission('workouts.manage'));

        UserPermission::create([
            'user_id' => $member->id,
            'permission' => 'members.view',
        ]);
        $this->assertFalse($member->fresh()->hasPermission('members.view'));
    }
}

