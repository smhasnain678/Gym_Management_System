<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\GymSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacRouteProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        GymSetting::firstOrCreate([], [
            'gym_name' => 'WarmUp Fitness',
            'owner_name' => 'Admin Owner',
            'phone' => '1234567890',
            'email' => 'info@warmup.test',
            'currency' => 'PKR',
        ]);
    }

    public function test_non_admin_cannot_access_expenses_routes(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);
        $member = User::factory()->create(['role' => 'member', 'is_active' => true]);

        foreach ([$trainer, $receptionist, $member] as $user) {
            $this->actingAs($user)->get(route('expenses.index'))->assertStatus(403);
            $this->actingAs($user)->post(route('expenses.store'), [])->assertStatus(403);
            $this->actingAs($user)->post(route('expense-categories.store'), [])->assertStatus(403);
        }
    }

    public function test_non_admin_cannot_access_reports_routes(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);

        foreach ([$trainer, $receptionist] as $user) {
            $this->actingAs($user)->get(route('reports.index'))->assertStatus(403);
            $this->actingAs($user)->get(route('reports.revenue'))->assertStatus(403);
            $this->actingAs($user)->get(route('reports.attendance'))->assertStatus(403);
            $this->actingAs($user)->get(route('reports.members'))->assertStatus(403);
            $this->actingAs($user)->get(route('reports.memberships'))->assertStatus(403);
            $this->actingAs($user)->get(route('reports.trainers'))->assertStatus(403);
            $this->actingAs($user)->get(route('reports.fees'))->assertStatus(403);
            $this->actingAs($user)->get(route('reports.expenses'))->assertStatus(403);
        }
    }

    public function test_non_admin_cannot_access_settings_routes(): void
    {
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);

        $this->actingAs($receptionist)->get(route('settings.index'))->assertStatus(403);
        $this->actingAs($receptionist)->patch(route('settings.update'), [])->assertStatus(403);
    }

    public function test_non_admin_cannot_access_backup_routes(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);

        $this->actingAs($trainer)->get(route('settings.backup.download'))->assertStatus(403);
        $this->actingAs($trainer)->post(route('settings.backup.restore'), [])->assertStatus(403);
    }

    public function test_non_admin_cannot_access_activity_logs(): void
    {
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);

        $this->actingAs($receptionist)->get(route('activity-logs.index'))->assertStatus(403);
    }

    public function test_non_admin_cannot_access_offline_sync_api(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);
        $member = User::factory()->create(['role' => 'member', 'is_active' => true]);

        foreach ([$trainer, $receptionist, $member] as $user) {
            $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
                'actions' => [],
            ]);
            $response->assertStatus(403);
        }
    }

    public function test_admin_can_access_protected_routes(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->get(route('expenses.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('reports.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('settings.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('activity-logs.index'))->assertStatus(200);
    }

    public function test_migrations_rollback_and_reapply_safely(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 2])->assertExitCode(0);
        $this->artisan('migrate')->assertExitCode(0);
    }
}
