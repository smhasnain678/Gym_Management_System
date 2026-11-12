<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\FeePayment;
use App\Models\GymSetting;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\MemberMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MemberLoginAccountTest extends TestCase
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

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role'      => 'admin',
            'is_active' => true,
        ]);
    }

    private function createMember(array $attributes = []): Member
    {
        return Member::create(array_merge([
            'name'         => 'Test Member',
            'email'        => 'real.member@example.com',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ], $attributes));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 1. Admin can create a member login account
    // ─────────────────────────────────────────────────────────────────────────
    public function test_admin_can_create_member_login_account_with_provided_password(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember(['email' => 'real.email@example.com']);

        $response = $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password'              => 'securePass123',
            'password_confirmation' => 'securePass123',
        ]);

        $response->assertRedirect(route('members.show', $member));
        $response->assertSessionHas('generated_password', 'securePass123');

        $member->refresh();
        $this->assertNotNull($member->user_id);

        $user = User::find($member->user_id);
        $this->assertNotNull($user);
        $this->assertEquals('member', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('securePass123', $user->password));

        // Activity log recorded
        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $admin->id,
            'action'       => 'Member Login Account Created',
            'subject_type' => Member::class,
            'subject_id'   => $member->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. Non-admin cannot create an account (403)
    // ─────────────────────────────────────────────────────────────────────────
    public function test_non_admin_cannot_create_member_login_account(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);
        $otherMember = User::factory()->create(['role' => 'member', 'is_active' => true]);

        $member = $this->createMember();

        foreach ([$trainer, $receptionist, $otherMember] as $user) {
            $response = $this->actingAs($user)->post(route('members.create-login', $member), [
                'password'              => 'securePass123',
                'password_confirmation' => 'securePass123',
            ]);
            $response->assertStatus(403);
        }

        $member->refresh();
        $this->assertNull($member->user_id);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. A second account for the same member is blocked
    // ─────────────────────────────────────────────────────────────────────────
    public function test_second_account_creation_for_already_linked_member_is_blocked(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        // First creation succeeds
        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'firstPass123',
        ]);
        $member->refresh();
        $initialUserId = $member->user_id;
        $this->assertNotNull($initialUserId);

        // Second creation attempt is blocked
        $response = $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'secondPass123',
        ]);

        $response->assertSessionHas('error');
        $member->refresh();
        $this->assertEquals($initialUserId, $member->user_id);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. Synthetic email format is lowercase and uses member code
    // ─────────────────────────────────────────────────────────────────────────
    public function test_synthetic_email_format_is_always_lowercase_with_member_code(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember(['code' => 'MEM-9988']);

        $this->actingAs($admin)->post(route('members.create-login', $member));

        $member->refresh();
        $user = User::find($member->user_id);

        $this->assertEquals('mem-9988@member.warmup.local', $user->email);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 5. Member's real email remains unchanged
    // ─────────────────────────────────────────────────────────────────────────
    public function test_member_real_email_remains_unchanged(): void
    {
        $admin = $this->createAdmin();
        $realEmail = 'athlete@personalmail.com';
        $member = $this->createMember(['email' => $realEmail]);

        $this->actingAs($admin)->post(route('members.create-login', $member));

        $member->refresh();
        $this->assertEquals($realEmail, $member->email);

        $user = User::find($member->user_id);
        $this->assertNotEquals($realEmail, $user->email);
        $this->assertEquals(strtolower($member->code) . '@member.warmup.local', $user->email);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 6. Plaintext password is not stored or included in application/activity logs
    // ─────────────────────────────────────────────────────────────────────────
    public function test_plaintext_password_is_never_stored_in_database_or_activity_logs(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();
        $plainPassword = 'superSecretPassword99!';

        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password'              => $plainPassword,
            'password_confirmation' => $plainPassword,
        ]);

        // Check users table
        $member->refresh();
        $user = User::find($member->user_id);
        $this->assertNotEquals($plainPassword, $user->password);
        $this->assertTrue(Hash::check($plainPassword, $user->password));

        // Check activity logs
        $logs = ActivityLog::where('subject_id', $member->id)->get();
        $this->assertNotEmpty($logs);
        foreach ($logs as $log) {
            $this->assertStringNotContainsString($plainPassword, $log->description);
            $this->assertStringNotContainsString($plainPassword, (string) $log->action);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 7. Generated password meets minimum length and is shown only once
    // ─────────────────────────────────────────────────────────────────────────
    public function test_generated_password_meets_minimum_length_and_is_flashed_once(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        // Empty password triggers auto-generation
        $response = $this->actingAs($admin)->post(route('members.create-login', $member));

        $response->assertRedirect(route('members.show', $member));
        $generatedPassword = session('generated_password');
        $this->assertNotEmpty($generatedPassword);
        $this->assertGreaterThanOrEqual(8, strlen($generatedPassword));

        $member->refresh();
        $user = User::find($member->user_id);
        $this->assertTrue(Hash::check($generatedPassword, $user->password));

        // Following request (subsequent page load) must not expose the generated password again
        $subsequentResponse = $this->actingAs($admin)->get(route('members.show', $member));
        $this->assertNull(session('generated_password'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 8. Admin can reset a member password
    // ─────────────────────────────────────────────────────────────────────────
    public function test_admin_can_reset_member_password(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        // Create initial account
        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'initialPass123',
        ]);
        $member->refresh();

        // Reset with new password
        $response = $this->actingAs($admin)->post(route('members.reset-password', $member), [
            'password'              => 'brandNewPass456',
            'password_confirmation' => 'brandNewPass456',
        ]);

        $response->assertRedirect(route('members.show', $member));
        $response->assertSessionHas('generated_password', 'brandNewPass456');

        $user = User::find($member->user_id);
        $this->assertFalse(Hash::check('initialPass123', $user->password));
        $this->assertTrue(Hash::check('brandNewPass456', $user->password));

        // Activity log recorded
        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $admin->id,
            'action'       => 'Member Login Password Reset',
            'subject_type' => Member::class,
            'subject_id'   => $member->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 9. Non-admin cannot reset a password
    // ─────────────────────────────────────────────────────────────────────────
    public function test_non_admin_cannot_reset_member_password(): void
    {
        $admin = $this->createAdmin();
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);

        $member = $this->createMember();
        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'originalPass123',
        ]);
        $member->refresh();

        foreach ([$trainer, $receptionist] as $user) {
            $response = $this->actingAs($user)->post(route('members.reset-password', $member), [
                'password'              => 'hackedPass123',
                'password_confirmation' => 'hackedPass123',
            ]);
            $response->assertStatus(403);
        }

        $user = User::find($member->user_id);
        $this->assertTrue(Hash::check('originalPass123', $user->password));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 10. Admin can unlink/deactivate a member account without deleting member history
    // ─────────────────────────────────────────────────────────────────────────
    public function test_admin_can_unlink_and_deactivate_member_account_preserving_history(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        // Create membership plan, membership, payment, and attendance history
        $plan = MembershipPlan::create([
            'name'          => 'Monthly Pass',
            'duration_days' => 30,
            'price'         => 5000,
            'is_active'     => true,
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addWeeks(4)->toDateString(),
            'total_amount'       => 5000,
            'paid_amount'        => 5000,
            'remaining_amount'   => 0,
            'status'             => 'active',
        ]);
        $payment = FeePayment::create([
            'member_id'            => $member->id,
            'member_membership_id' => $membership->id,
            'amount_paid'          => 5000,
            'payment_date'         => now()->toDateString(),
            'payment_method'       => 'cash',
        ]);
        $attendance = Attendance::create([
            'member_id' => $member->id,
            'date'      => now()->toDateString(),
            'check_in'  => now()->toTimeString(),
            'status'    => 'present',
        ]);

        // Create login account
        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'secretPass123',
        ]);
        $member->refresh();
        $linkedUserId = $member->user_id;

        // Unlink account
        $response = $this->actingAs($admin)->post(route('members.unlink-login', $member));
        $response->assertRedirect(route('members.show', $member));

        // Member still exists, user_id is cleared
        $member->refresh();
        $this->assertNull($member->user_id);
        $this->assertNull($member->deleted_at);

        // Linked user still exists but is inactive
        $user = User::find($linkedUserId);
        $this->assertNotNull($user);
        $this->assertFalse($user->is_active);

        // History preserved completely
        $this->assertDatabaseHas('members', ['id' => $member->id]);
        $this->assertDatabaseHas('member_memberships', ['id' => $membership->id]);
        $this->assertDatabaseHas('fee_payments', ['id' => $payment->id]);
        $this->assertDatabaseHas('attendances', ['id' => $attendance->id]);

        // Activity log recorded
        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $admin->id,
            'action'       => 'Member Login Account Unlinked',
            'subject_type' => Member::class,
            'subject_id'   => $member->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 11. Non-admin cannot unlink/deactivate an account
    // ─────────────────────────────────────────────────────────────────────────
    public function test_non_admin_cannot_unlink_member_account(): void
    {
        $admin = $this->createAdmin();
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);
        $receptionist = User::factory()->create(['role' => 'receptionist', 'is_active' => true]);

        $member = $this->createMember();
        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'secretPass123',
        ]);
        $member->refresh();
        $userId = $member->user_id;

        foreach ([$trainer, $receptionist] as $user) {
            $response = $this->actingAs($user)->post(route('members.unlink-login', $member));
            $response->assertStatus(403);
        }

        $member->refresh();
        $this->assertEquals($userId, $member->user_id);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 12. Soft-deleting a member deactivates the linked user
    // ─────────────────────────────────────────────────────────────────────────
    public function test_soft_deleting_member_deactivates_linked_user(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'secretPass123',
        ]);
        $member->refresh();
        $user = User::find($member->user_id);
        $this->assertTrue($user->is_active);

        // Soft-delete member
        $member->delete();

        $user->refresh();
        $this->assertFalse($user->is_active);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 13. Restoring a member does not automatically reactivate the user
    // ─────────────────────────────────────────────────────────────────────────
    public function test_restoring_member_does_not_automatically_reactivate_user(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'secretPass123',
        ]);
        $member->refresh();
        $user = User::find($member->user_id);

        $member->delete();
        $user->refresh();
        $this->assertFalse($user->is_active);

        // Restore member
        $member->restore();

        // Linked user must remain inactive
        $user->refresh();
        $this->assertFalse($user->is_active);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 14. Member can log in through the Member card using the created account
    // ─────────────────────────────────────────────────────────────────────────
    public function test_member_can_log_in_via_member_card_with_created_credentials(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password'              => 'memberSecret123',
            'password_confirmation' => 'memberSecret123',
        ]);
        $member->refresh();

        // Logout admin before logging in as member
        auth()->logout();

        // Attempt login via member portal card
        $response = $this->post(route('login'), [
            'portal'   => 'member',
            'code'     => $member->code,
            'password' => 'memberSecret123',
        ]);

        $response->assertRedirect(route('member.dashboard'));
        $this->assertAuthenticatedAs(User::find($member->user_id));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 15. Inactive member account cannot log in
    // ─────────────────────────────────────────────────────────────────────────
    public function test_inactive_member_account_cannot_log_in(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'memberSecret123',
        ]);
        $member->refresh();

        // Deactivate user directly
        User::where('id', $member->user_id)->update(['is_active' => false]);

        // Logout admin before logging in as member
        auth()->logout();

        $response = $this->post(route('login'), [
            'portal'   => 'member',
            'code'     => $member->code,
            'password' => 'memberSecret123',
        ]);

        $response->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 16. After unlinking, creating account again reuses existing user and avoids unique collision
    // ─────────────────────────────────────────────────────────────────────────
    public function test_recreating_account_after_unlinking_reuses_existing_user(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        // 1. Create account
        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'passwordOne123',
        ]);
        $member->refresh();
        $firstUserId = $member->user_id;

        // 2. Unlink account
        $this->actingAs($admin)->post(route('members.unlink-login', $member));
        $member->refresh();
        $this->assertNull($member->user_id);

        $initialUser = User::find($firstUserId);
        $this->assertFalse($initialUser->is_active);

        // 3. Create account again for the same member
        $response = $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password'              => 'passwordTwo456',
            'password_confirmation' => 'passwordTwo456',
        ]);

        $response->assertRedirect(route('members.show', $member));

        $member->refresh();
        // Must reuse the existing user record rather than throwing unique email constraint
        $this->assertEquals($firstUserId, $member->user_id);

        $reusedUser = User::find($firstUserId);
        $this->assertTrue($reusedUser->is_active);
        $this->assertTrue(Hash::check('passwordTwo456', $reusedUser->password));

        // Count of users with this email must be strictly 1
        $this->assertEquals(1, User::where('email', $reusedUser->email)->count());
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 17. Restoring a member keeps linked account inactive
    // ─────────────────────────────────────────────────────────────────────────
    public function test_restoring_member_keeps_linked_account_inactive(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'secretPass123',
        ]);
        $member->refresh();
        $userId = $member->user_id;

        $member->delete();
        $this->assertFalse(User::find($userId)->is_active);

        $member->restore();
        $member->refresh();

        $this->assertEquals($userId, $member->user_id);
        $this->assertFalse(User::find($userId)->is_active);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 18. Admin can manually reactivate a restored member's linked account
    // ─────────────────────────────────────────────────────────────────────────
    public function test_admin_can_manually_reactivate_restored_member_login(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'secretPass123',
        ]);
        $member->refresh();
        $userId = $member->user_id;

        $member->delete();
        $member->restore();

        // Reactivate login
        $response = $this->actingAs($admin)->post(route('members.reactivate-login', $member));
        $response->assertRedirect(route('members.show', $member));

        $user = User::find($userId);
        $this->assertTrue($user->is_active);

        // Activity log recorded
        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $admin->id,
            'action'       => 'Member Login Account Reactivated',
            'subject_type' => Member::class,
            'subject_id'   => $member->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 19. Offline-sync member_delete deactivates linked user account
    // ─────────────────────────────────────────────────────────────────────────
    public function test_offline_sync_member_delete_deactivates_linked_user(): void
    {
        $admin = $this->createAdmin();
        $member = $this->createMember();

        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'secretPass123',
        ]);
        $member->refresh();
        $user = User::find($member->user_id);
        $this->assertTrue($user->is_active);

        // Perform offline sync member_delete
        $response = $this->actingAs($admin)->postJson('/api/offline/sync', [
            'actions' => [
                [
                    'type' => 'member_delete',
                    'data' => [
                        'id' => $member->id,
                    ],
                ],
            ],
        ]);

        $response->assertStatus(200);

        $member->refresh();
        $this->assertTrue($member->trashed());

        $user->refresh();
        $this->assertFalse($user->is_active);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 20. Admin sees the Member Portal Account card on the show page
    // ─────────────────────────────────────────────────────────────────────────
    public function test_admin_sees_member_portal_card_on_show_page(): void
    {
        $admin  = $this->createAdmin();
        $member = $this->createMember();

        $response = $this->actingAs($admin)->get(route('members.show', $member));

        $response->assertStatus(200);
        $response->assertSee('Member Portal Account');
        $response->assertSee('member-portal-card');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 21. Non-admin does NOT see the Member Portal Account card
    // ─────────────────────────────────────────────────────────────────────────
    public function test_non_admin_does_not_see_member_portal_card(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'is_active' => true]);
        $member  = $this->createMember();

        $response = $this->actingAs($trainer)->get(route('members.show', $member));

        // Trainer is redirected (403) or denied by role middleware; either way no card shown
        $response->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 22. Flash password banner appears on show page immediately after creation
    // ─────────────────────────────────────────────────────────────────────────
    public function test_flash_password_banner_appears_after_account_creation(): void
    {
        $admin  = $this->createAdmin();
        $member = $this->createMember();

        // Create account with explicit password
        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'ShowMeOnce99!',
        ]);

        // Follow redirect to show page — the flash is still in session
        $response = $this->actingAs($admin)->get(route('members.show', $member));

        $response->assertStatus(200);
        $response->assertSee('ShowMeOnce99!');
        $response->assertSee('password-banner');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 23. Flash password banner does NOT appear on a subsequent reload
    // ─────────────────────────────────────────────────────────────────────────
    public function test_flash_password_banner_absent_on_second_load(): void
    {
        $admin  = $this->createAdmin();
        $member = $this->createMember();

        // Create account
        $this->actingAs($admin)->post(route('members.create-login', $member), [
            'password' => 'ShowMeOnce99!',
        ]);

        // First load — consumes the flash
        $this->actingAs($admin)->get(route('members.show', $member));

        // Second load — flash must be gone
        $response = $this->actingAs($admin)->get(route('members.show', $member));

        $response->assertStatus(200);
        $response->assertDontSee('ShowMeOnce99!');
        $response->assertDontSee('password-banner');
    }
}
