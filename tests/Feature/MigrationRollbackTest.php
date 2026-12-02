<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationRollbackTest extends TestCase
{
    public function test_all_migrations_can_be_rolled_back_cleanly_on_sqlite(): void
    {
        // Ensure fresh database state with all migrations executed
        $freshCode = Artisan::call('migrate:fresh');
        $this->assertSame(0, $freshCode, 'migrate:fresh failed: ' . Artisan::output());

        // Verify key tables exist after migrate:fresh
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('members'));
        $this->assertTrue(Schema::hasTable('member_workout_plans'));
        $this->assertTrue(Schema::hasTable('member_diet_plans'));
        $this->assertTrue(Schema::hasTable('synced_mutations'));

        // Roll back all migrations
        $resetCode = Artisan::call('migrate:reset');
        $this->assertSame(0, $resetCode, 'migrate:reset failed: ' . Artisan::output());

        // Verify all tables have been dropped cleanly
        $this->assertFalse(Schema::hasTable('synced_mutations'));
        $this->assertFalse(Schema::hasTable('member_diet_meals'));
        $this->assertFalse(Schema::hasTable('member_diet_plans'));
        $this->assertFalse(Schema::hasTable('member_workout_exercises'));
        $this->assertFalse(Schema::hasTable('member_workout_plans'));
        $this->assertFalse(Schema::hasTable('user_permissions'));
        $this->assertFalse(Schema::hasTable('member_code_sequences'));
        $this->assertFalse(Schema::hasTable('activity_logs'));
        $this->assertFalse(Schema::hasTable('notifications'));
        $this->assertFalse(Schema::hasTable('expenses'));
        $this->assertFalse(Schema::hasTable('expense_categories'));
        $this->assertFalse(Schema::hasTable('fee_payments'));
        $this->assertFalse(Schema::hasTable('attendances'));
        $this->assertFalse(Schema::hasTable('member_memberships'));
        $this->assertFalse(Schema::hasTable('members'));
        $this->assertFalse(Schema::hasTable('trainers'));
        $this->assertFalse(Schema::hasTable('membership_plans'));
        $this->assertFalse(Schema::hasTable('gym_settings'));
        $this->assertFalse(Schema::hasTable('users'));
    }
}
