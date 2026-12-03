<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateOwnerCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_owner_admin_account_with_hashed_password(): void
    {
        $password = 'OwnerSecret123';

        $this->artisan('warmup:create-owner')
            ->expectsQuestion('Owner name', 'Jane Owner')
            ->expectsQuestion('Owner email', 'owner@warmup.test')
            ->expectsQuestion('Password (min 8 characters)', $password)
            ->expectsQuestion('Confirm password', $password)
            ->assertExitCode(0);

        $user = User::where('email', 'owner@warmup.test')->first();

        $this->assertNotNull($user);
        $this->assertSame('Jane Owner', $user->name);
        $this->assertSame('admin', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public function test_rejects_duplicate_email(): void
    {
        User::factory()->create([
            'email' => 'owner@warmup.test',
            'role'  => 'admin',
        ]);

        $this->artisan('warmup:create-owner')
            ->expectsQuestion('Owner name', 'Duplicate Owner')
            ->expectsQuestion('Owner email', 'owner@warmup.test')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_rejects_duplicate_email_case_insensitively(): void
    {
        User::factory()->create([
            'email' => 'owner@warmup.test',
            'role'  => 'admin',
        ]);

        $this->artisan('warmup:create-owner')
            ->expectsQuestion('Owner name', 'Duplicate Owner')
            ->expectsQuestion('Owner email', 'Owner@WarmUp.Test')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_rejects_short_password(): void
    {
        $this->artisan('warmup:create-owner')
            ->expectsQuestion('Owner name', 'Jane Owner')
            ->expectsQuestion('Owner email', 'owner@warmup.test')
            ->expectsQuestion('Password (min 8 characters)', 'short7')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'owner@warmup.test']);
    }

    public function test_rejects_mismatched_password_confirmation(): void
    {
        $this->artisan('warmup:create-owner')
            ->expectsQuestion('Owner name', 'Jane Owner')
            ->expectsQuestion('Owner email', 'owner@warmup.test')
            ->expectsQuestion('Password (min 8 characters)', 'OwnerSecret123')
            ->expectsQuestion('Confirm password', 'DifferentSecret123')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'owner@warmup.test']);
    }

    public function test_rejects_invalid_email_format(): void
    {
        $this->artisan('warmup:create-owner')
            ->expectsQuestion('Owner name', 'Jane Owner')
            ->expectsQuestion('Owner email', 'not-a-valid-email')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }
}
