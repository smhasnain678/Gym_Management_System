<?php

namespace Tests\Feature;

use App\Models\GymSetting;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MemberCodeAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        GymSetting::firstOrCreate([], [
            'gym_name'   => 'WarmUp Fitness',
            'owner_name' => 'Admin Owner',
            'phone'      => '1234567890',
            'email'      => 'info@warmup.test',
            'currency'   => 'PKR',
        ]);
    }

    private function createMemberWithUser(array $memberOverrides = [], array $userOverrides = []): array
    {
        $code = $memberOverrides['code'] ?? null;

        $user = User::factory()->create(array_merge([
            'role'      => 'member',
            'password'  => Hash::make('password123'),
            'is_active' => true,
        ], $userOverrides));

        $memberData = array_merge([
            'name'         => 'Test Member',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
            'user_id'      => $user->id,
        ], $memberOverrides);

        if ($code) {
            $memberData['code'] = $code;
        }

        $member = Member::create($memberData);

        // Update user email to synthetic email {code}@member.warmup.local
        $user->update(['email' => strtolower($member->code) . '@member.warmup.local']);

        return [$member, $user];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Portal Rendering
    // ─────────────────────────────────────────────────────────────────────────

    public function test_login_page_renders_three_card_portal(): void
    {
        $response = $this->get(route('login'));
        $response->assertStatus(200);
        $response->assertSee('portal', false);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Owner Card
    // ─────────────────────────────────────────────────────────────────────────

    public function test_owner_card_authenticates_admin_and_redirects_to_dashboard(): void
    {
        $admin = User::factory()->create([
            'email'     => 'admin@warmup.test',
            'password'  => Hash::make('secret123'),
            'role'      => 'admin',
            'is_active' => true,
        ]);

        $response = $this->post(route('login'), [
            'portal'   => 'owner',
            'email'    => 'admin@warmup.test',
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_owner_card_rejects_non_admin_with_card_mismatch_error(): void
    {
        $trainer = User::factory()->create([
            'email'     => 'trainer@warmup.test',
            'password'  => Hash::make('secret123'),
            'role'      => 'trainer',
            'is_active' => true,
        ]);

        $receptionist = User::factory()->create([
            'email'     => 'receptionist@warmup.test',
            'password'  => Hash::make('secret123'),
            'role'      => 'receptionist',
            'is_active' => true,
        ]);

        foreach ([$trainer, $receptionist] as $user) {
            $response = $this->post(route('login'), [
                'portal'   => 'owner',
                'email'    => $user->email,
                'password' => 'secret123',
            ]);

            $response->assertRedirect();
            $response->assertSessionHasErrors(['email' => 'Invalid credentials for this portal.']);
            $this->assertGuest();
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Staff Card
    // ─────────────────────────────────────────────────────────────────────────

    public function test_staff_card_authenticates_trainer_and_redirects_to_trainer_dashboard(): void
    {
        $trainer = User::factory()->create([
            'email'     => 'trainer@warmup.test',
            'password'  => Hash::make('secret123'),
            'role'      => 'trainer',
            'is_active' => true,
        ]);

        $response = $this->post(route('login'), [
            'portal'   => 'staff',
            'email'    => 'trainer@warmup.test',
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('trainer.dashboard'));
        $this->assertAuthenticatedAs($trainer);
    }

    public function test_staff_card_authenticates_receptionist_and_redirects_to_staff_dashboard(): void
    {
        $receptionist = User::factory()->create([
            'email'     => 'receptionist@warmup.test',
            'password'  => Hash::make('secret123'),
            'role'      => 'receptionist',
            'is_active' => true,
        ]);

        $response = $this->post(route('login'), [
            'portal'   => 'staff',
            'email'    => 'receptionist@warmup.test',
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('staff.dashboard'));
        $this->assertAuthenticatedAs($receptionist);
    }

    public function test_staff_card_rejects_admin_and_member_with_card_mismatch_error(): void
    {
        $admin = User::factory()->create([
            'email'     => 'admin@warmup.test',
            'password'  => Hash::make('secret123'),
            'role'      => 'admin',
            'is_active' => true,
        ]);

        [$member, $memberUser] = $this->createMemberWithUser([], [
            'password' => Hash::make('secret123'),
        ]);

        foreach ([$admin, $memberUser] as $user) {
            $response = $this->post(route('login'), [
                'portal'   => 'staff',
                'email'    => $user->email,
                'password' => 'password123',
            ]);

            $response->assertRedirect();
            $response->assertSessionHasErrors(['email' => 'Invalid credentials for this portal.']);
            $this->assertGuest();
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Member Card
    // ─────────────────────────────────────────────────────────────────────────

    public function test_member_card_authenticates_member_and_redirects_to_member_dashboard(): void
    {
        [$member, $user] = $this->createMemberWithUser([], ['password' => Hash::make('secret123')]);

        $response = $this->post(route('login'), [
            'portal'   => 'member',
            'code'     => $member->code,
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('member.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_member_card_rejects_code_only_attempt_without_password(): void
    {
        [$member, $user] = $this->createMemberWithUser();

        $response = $this->post(route('login'), [
            'portal' => 'member',
            'code'   => $member->code,
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_member_card_rejects_unlinked_member(): void
    {
        $member = Member::create([
            'name'         => 'Unlinked Member',
            'phone'        => '03009990001',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
            'user_id'      => null,
        ]);

        $response = $this->post(route('login'), [
            'portal'   => 'member',
            'code'     => $member->code,
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_member_card_rejects_suspended_member(): void
    {
        [$member, $user] = $this->createMemberWithUser(['status' => 'suspended']);

        $response = $this->post(route('login'), [
            'portal'   => 'member',
            'code'     => $member->code,
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_member_card_rejects_soft_deleted_member(): void
    {
        [$member, $user] = $this->createMemberWithUser();
        $member->delete(); // soft delete

        $response = $this->post(route('login'), [
            'portal'   => 'member',
            'code'     => $member->code,
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_member_card_rejects_inactive_user(): void
    {
        [$member, $user] = $this->createMemberWithUser([], ['is_active' => false]);

        $response = $this->post(route('login'), [
            'portal'   => 'member',
            'code'     => $member->code,
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_member_card_is_rate_limited(): void
    {
        [$member, $user] = $this->createMemberWithUser();
        RateLimiter::clear('member-login:' . strtolower($member->code) . '|127.0.0.1');

        // 5 consecutive failed attempts
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login'), [
                'portal'   => 'member',
                'code'     => $member->code,
                'password' => 'wrong-pass',
            ]);
        }

        // 6th attempt must be rate-limited
        $response = $this->post(route('login'), [
            'portal'   => 'member',
            'code'     => $member->code,
            'password' => 'wrong-pass',
        ]);

        $response->assertSessionHasErrors('code');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('code'));
    }

    public function test_member_card_login_and_throttling_use_file_cache_store_without_cache_table(): void
    {
        $this->assertFalse(Schema::hasTable('cache'));

        [$member, $user] = $this->createMemberWithUser();

        $originalDefault = config('cache.default');
        $originalPath = config('cache.stores.file.path');
        $originalLockPath = config('cache.stores.file.lock_path');
        $tempCachePath = storage_path('framework/testing-member-cache-' . uniqid('', true));

        $resetCacheAndLimiter = function (): void {
            app()->forgetInstance('cache');
            app()->forgetInstance('cache.store');
            app()->forgetInstance(CacheRateLimiter::class);
            Cache::clearResolvedInstances();
            RateLimiter::clearResolvedInstances();
        };

        File::ensureDirectoryExists($tempCachePath);

        try {
            config([
                'cache.default' => 'file',
                'cache.stores.file.path' => $tempCachePath,
                'cache.stores.file.lock_path' => $tempCachePath,
            ]);
            $resetCacheAndLimiter();

            $this->assertInstanceOf(FileStore::class, Cache::getStore());

            DB::enableQueryLog();
            DB::flushQueryLog();

            // 5 consecutive failed attempts must write rate-limit state to the file cache store.
            for ($i = 0; $i < 5; $i++) {
                $this->post(route('login'), [
                    'portal'   => 'member',
                    'code'     => $member->code,
                    'password' => 'wrong-pass',
                ])->assertSessionHasErrors('code');
            }

            $throttledResponse = $this->post(route('login'), [
                'portal'   => 'member',
                'code'     => $member->code,
                'password' => 'wrong-pass',
            ]);

            $throttledResponse->assertSessionHasErrors('code');
            $this->assertStringContainsString('Too many login attempts', session('errors')->first('code'));
            $this->assertNotEmpty(File::allFiles($tempCachePath));

            RateLimiter::clear('member-login:' . strtolower($member->code) . '|127.0.0.1');

            $validResponse = $this->post(route('login'), [
                'portal'   => 'member',
                'code'     => $member->code,
                'password' => 'password123',
            ]);

            $validResponse->assertRedirect(route('member.dashboard'));
            $this->assertAuthenticatedAs($user);

            foreach (array_column(DB::getQueryLog(), 'query') as $sql) {
                $this->assertDoesNotMatchRegularExpression('/\b(into|from|update|table)\s+["`\[]?(?:\w+\.)?cache\b/i', $sql);
            }
        } finally {
            DB::disableQueryLog();
            config([
                'cache.default' => $originalDefault,
                'cache.stores.file.path' => $originalPath,
                'cache.stores.file.lock_path' => $originalLockPath,
            ]);
            $resetCacheAndLimiter();
            File::deleteDirectory($tempCachePath);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Deny-by-Default: Remaining Routes Protected
    // ─────────────────────────────────────────────────────────────────────────

    public function test_non_admin_cannot_access_gated_admin_routes(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);
        $member = User::factory()->create(['role' => 'member', 'is_active' => true]);

        foreach ([$trainer, $receptionist, $member] as $user) {
            $this->actingAs($user)->get(route('dashboard'))->assertStatus(403);
            $this->actingAs($user)->get(route('members.index'))->assertStatus(403);
            $this->actingAs($user)->get(route('trainers.index'))->assertStatus(403);
            $this->actingAs($user)->get(route('fees.index'))->assertStatus(403);
            $this->actingAs($user)->get(route('attendances.index'))->assertStatus(403);
            $this->actingAs($user)->get(route('membership-plans.index'))->assertStatus(403);
            $this->actingAs($user)->get(route('api.search'))->assertStatus(403);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Stub Dashboard Route Protection (role-specific middleware)
    // ─────────────────────────────────────────────────────────────────────────

    public function test_trainer_dashboard_accessible_only_to_trainer(): void
    {
        $trainer      = User::factory()->create(['role' => 'trainer',      'is_active' => true]);
        $admin        = User::factory()->create(['role' => 'admin',        'is_active' => true]);
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);
        $member       = User::factory()->create(['role' => 'member',       'is_active' => true]);

        $this->actingAs($trainer)->get(route('trainer.dashboard'))->assertStatus(200);

        foreach ([$admin, $receptionist, $member] as $other) {
            $this->actingAs($other)->get(route('trainer.dashboard'))->assertStatus(403);
        }
    }

    public function test_staff_dashboard_accessible_only_to_receptionist(): void
    {
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);
        $admin        = User::factory()->create(['role' => 'admin',        'is_active' => true]);
        $trainer      = User::factory()->create(['role' => 'trainer',      'is_active' => true]);
        $member       = User::factory()->create(['role' => 'member',       'is_active' => true]);

        $this->actingAs($receptionist)->get(route('staff.dashboard'))->assertStatus(200);

        foreach ([$admin, $trainer, $member] as $other) {
            $this->actingAs($other)->get(route('staff.dashboard'))->assertStatus(403);
        }
    }

    public function test_member_dashboard_accessible_only_to_member(): void
    {
        $member       = User::factory()->create(['role' => 'member',       'is_active' => true]);
        $admin        = User::factory()->create(['role' => 'admin',        'is_active' => true]);
        $trainer      = User::factory()->create(['role' => 'trainer',      'is_active' => true]);
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);

        $this->actingAs($member)->get(route('member.dashboard'))->assertStatus(200);

        foreach ([$admin, $trainer, $receptionist] as $other) {
            $this->actingAs($other)->get(route('member.dashboard'))->assertStatus(403);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Admin can reach all gated routes (restore from 095da13)
    // ─────────────────────────────────────────────────────────────────────────

    public function test_admin_can_access_gated_admin_routes(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->get(route('dashboard'))->assertStatus(200);
        $this->actingAs($admin)->get(route('members.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('trainers.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('fees.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('attendances.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('membership-plans.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('api.search'))->assertStatus(200);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Forgot Password: synthetic member emails are blocked
    // ─────────────────────────────────────────────────────────────────────────

    public function test_forgot_password_blocks_synthetic_member_email(): void
    {
        // Create a linked member account whose user email is synthetic
        [$member, $memberUser] = $this->createMemberWithUser([], [
            'password' => Hash::make('password123'),
        ]);

        // Confirm the synthetic email format
        $syntheticEmail = $memberUser->email;
        $this->assertStringEndsWith('@member.warmup.local', $syntheticEmail);

        // 1. POST to forgot-password with the synthetic email
        $response = $this->post(route('password.email'), [
            'email' => $syntheticEmail,
        ]);

        // 2. Must NOT write a reset token for the synthetic email
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $syntheticEmail]);

        // 3. Must return the same generic back-with-status response as an unknown email
        $unknownResponse = $this->post(route('password.email'), [
            'email' => 'nobody@warmup.test',
        ]);

        // Both responses: back() (no redirect to reset form), session has 'status'
        $response->assertSessionHas('status');
        $unknownResponse->assertSessionHas('status');

        // Neither should redirect to the reset form; both stay on the forgot-password page.
        // The reset-password route contains 'reset-password' — verify neither redirects there.
        $this->assertStringNotContainsString(
            'reset-password',
            (string) $response->headers->get('Location', '')
        );
        $this->assertStringNotContainsString(
            'reset-password',
            (string) $unknownResponse->headers->get('Location', '')
        );

        // 4. Admin forgot-password flow must still work normally
        $admin = User::factory()->create([
            'role'      => 'admin',
            'is_active' => true,
            'email'     => 'admin-fp@warmup.test',
        ]);

        $adminResponse = $this->post(route('password.email'), [
            'email' => 'admin-fp@warmup.test',
        ]);

        // Admin email: redirects directly to the reset form (FYP flow) and writes a token
        $adminResponse->assertRedirect();
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'admin-fp@warmup.test']);
    }
}
