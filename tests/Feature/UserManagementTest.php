<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\GymSetting;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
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

    private function createTrainerUser(array $attributes = []): array
    {
        $trainer = Trainer::create([
            'name'           => 'Test Trainer',
            'phone'          => '03001112233',
            'gender'         => 'male',
            'specialization' => 'Fitness',
            'salary'         => 35000,
            'joining_date'   => now()->toDateString(),
            'is_active'      => true,
        ]);

        $user = User::factory()->create(array_merge([
            'role'      => 'trainer',
            'is_active' => true,
        ], $attributes));

        $trainer->update(['user_id' => $user->id]);

        return [$user, $trainer];
    }

    private function createReceptionistUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role'      => 'receptionist',
            'is_active' => true,
        ], $attributes));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Route Protection: Admin-Only Console
    // ─────────────────────────────────────────────────────────────────────────

    public function test_non_admin_cannot_access_user_management_console(): void
    {
        [$trainerUser] = $this->createTrainerUser();
        $receptionistUser = $this->createReceptionistUser();
        $memberUser = User::factory()->create(['role' => 'member', 'is_active' => true]);

        $targetUser = $this->createReceptionistUser();

        foreach ([$trainerUser, $receptionistUser, $memberUser] as $user) {
            $this->actingAs($user)->get(route('users.index'))->assertStatus(403);
            $this->actingAs($user)->get(route('users.create'))->assertStatus(403);
            $this->actingAs($user)->post(route('users.store'), [
                'name'     => 'Hacker',
                'email'    => 'hacker@warmup.test',
                'password' => 'password123',
                'role'     => 'receptionist',
            ])->assertStatus(403);
            $this->actingAs($user)->get(route('users.edit', $targetUser))->assertStatus(403);
            $this->actingAs($user)->put(route('users.update', $targetUser), [
                'name'  => 'Updated Name',
                'email' => $targetUser->email,
                'role'  => 'receptionist',
            ])->assertStatus(403);
            $this->actingAs($user)->patch(route('users.toggle-status', $targetUser))->assertStatus(403);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // List & Create Views
    // ─────────────────────────────────────────────────────────────────────────

    public function test_admin_can_access_user_list_showing_staff_only(): void
    {
        $admin = $this->createAdmin();
        [$trainerUser, $trainer] = $this->createTrainerUser(['name' => 'John Trainer']);
        $receptionistUser = $this->createReceptionistUser(['name' => 'Alice Receptionist']);

        // A member user must not be listed in staff console
        $memberUser = User::factory()->create([
            'name'      => 'Member Bob',
            'role'      => 'member',
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->get(route('users.index'));
        $response->assertStatus(200);
        $response->assertSee('John Trainer');
        $response->assertSee('Alice Receptionist');
        $response->assertDontSee('Member Bob');
    }

    public function test_admin_can_view_create_user_form_with_unlinked_trainers(): void
    {
        $admin = $this->createAdmin();

        $unlinkedTrainer = Trainer::create([
            'name'           => 'Available Trainer',
            'phone'          => '03009998877',
            'gender'         => 'male',
            'specialization' => 'Strength',
            'salary'         => 40000,
            'joining_date'   => now()->toDateString(),
            'is_active'      => true,
        ]);

        [$linkedUser, $linkedTrainer] = $this->createTrainerUser(['name' => 'Linked Trainer']);

        $response = $this->actingAs($admin)->get(route('users.create'));
        $response->assertStatus(200);
        $response->assertSee('Available Trainer');
        // Linked trainer shouldn't be available as an unlinked choice
        $response->assertDontSee('Linked Trainer (Already Linked)');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Create Users (Receptionist & Trainer)
    // ─────────────────────────────────────────────────────────────────────────

    public function test_admin_can_create_receptionist_with_allowed_permissions(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name'                  => 'Sarah Reception',
            'email'                 => 'sarah@warmup.test',
            'password'              => 'securePass123',
            'password_confirmation' => 'securePass123',
            'role'                  => 'receptionist',
            'permissions'           => ['members.view', 'fees.collect'],
        ]);

        $response->assertRedirect(route('users.index'));

        $user = User::where('email', 'sarah@warmup.test')->first();
        $this->assertNotNull($user);
        $this->assertEquals('receptionist', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('securePass123', $user->password));

        // Check permissions saved in user_permissions
        $this->assertDatabaseHas('user_permissions', ['user_id' => $user->id, 'permission' => 'members.view']);
        $this->assertDatabaseHas('user_permissions', ['user_id' => $user->id, 'permission' => 'fees.collect']);
        $this->assertDatabaseMissing('user_permissions', ['user_id' => $user->id, 'permission' => 'members.create']);

        // Check ActivityLog recorded
        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $admin->id,
            'action'       => 'User Created',
            'subject_type' => User::class,
            'subject_id'   => $user->id,
        ]);
    }

    public function test_creating_trainer_requires_unlinked_trainer_record(): void
    {
        $admin = $this->createAdmin();

        // 1. Missing trainer_id fails validation
        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name'                  => 'Mark Coach',
            'email'                 => 'mark@warmup.test',
            'password'              => 'securePass123',
            'password_confirmation' => 'securePass123',
            'role'                  => 'trainer',
            'permissions'           => ['members.view', 'workouts.manage'],
        ]);
        $response->assertSessionHasErrors('trainer_id');

        // 2. Already linked trainer_id fails validation
        [$linkedUser, $linkedTrainer] = $this->createTrainerUser();

        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name'                  => 'Mark Coach',
            'email'                 => 'mark@warmup.test',
            'password'              => 'securePass123',
            'password_confirmation' => 'securePass123',
            'role'                  => 'trainer',
            'trainer_id'            => $linkedTrainer->id,
            'permissions'           => ['members.view', 'workouts.manage'],
        ]);
        $response->assertSessionHasErrors('trainer_id');

        // 3. Unlinked trainer record succeeds and links record
        $unlinkedTrainer = Trainer::create([
            'name'           => 'Mark Coach Record',
            'phone'          => '03005556677',
            'gender'         => 'male',
            'specialization' => 'Cardio',
            'salary'         => 30000,
            'joining_date'   => now()->toDateString(),
            'is_active'      => true,
        ]);

        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name'                  => 'Mark Coach',
            'email'                 => 'mark@warmup.test',
            'password'              => 'securePass123',
            'password_confirmation' => 'securePass123',
            'role'                  => 'trainer',
            'trainer_id'            => $unlinkedTrainer->id,
            'permissions'           => ['members.view', 'workouts.manage'],
        ]);
        $response->assertRedirect(route('users.index'));

        $newUser = User::where('email', 'mark@warmup.test')->first();
        $this->assertNotNull($newUser);
        $this->assertEquals('trainer', $newUser->role);

        // Check trainers.user_id was set
        $unlinkedTrainer->refresh();
        $this->assertEquals($newUser->id, $unlinkedTrainer->user_id);

        $this->assertDatabaseHas('user_permissions', ['user_id' => $newUser->id, 'permission' => 'workouts.manage']);
    }

    public function test_cannot_create_user_with_admin_or_member_role(): void
    {
        $admin = $this->createAdmin();

        // Attempt admin creation
        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name'                  => 'Second Admin',
            'email'                 => 'admin2@warmup.test',
            'password'              => 'securePass123',
            'password_confirmation' => 'securePass123',
            'role'                  => 'admin',
        ]);
        $response->assertSessionHasErrors('role');

        // Attempt member creation
        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name'                  => 'Console Member',
            'email'                 => 'memberconsole@warmup.test',
            'password'              => 'securePass123',
            'password_confirmation' => 'securePass123',
            'role'                  => 'member',
        ]);
        $response->assertSessionHasErrors('role');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Role Ceiling & Permission Enforcement
    // ─────────────────────────────────────────────────────────────────────────

    public function test_server_rejects_permissions_outside_role_ceiling(): void
    {
        $admin = $this->createAdmin();

        $unlinkedTrainer = Trainer::create([
            'name'           => 'Ceiling Trainer',
            'phone'          => '03004443322',
            'gender'         => 'male',
            'specialization' => 'HIIT',
            'salary'         => 32000,
            'joining_date'   => now()->toDateString(),
            'is_active'      => true,
        ]);

        // Trainer role cannot have fees.collect (outside trainer ceiling)
        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name'                  => 'Violating Trainer',
            'email'                 => 'violating.trainer@warmup.test',
            'password'              => 'securePass123',
            'password_confirmation' => 'securePass123',
            'role'                  => 'trainer',
            'trainer_id'            => $unlinkedTrainer->id,
            'permissions'           => ['members.view', 'fees.collect'],
        ]);
        $response->assertSessionHasErrors('permissions');

        // Receptionist role cannot have workouts.manage (outside receptionist ceiling)
        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name'                  => 'Violating Receptionist',
            'email'                 => 'violating.receptionist@warmup.test',
            'password'              => 'securePass123',
            'password_confirmation' => 'securePass123',
            'role'                  => 'receptionist',
            'permissions'           => ['members.view', 'workouts.manage'],
        ]);
        $response->assertSessionHasErrors('permissions');

        // Admin-only items (admin invariants) can never be assigned to anyone
        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name'                  => 'Invariant Violator',
            'email'                 => 'invariant@warmup.test',
            'password'              => 'securePass123',
            'password_confirmation' => 'securePass123',
            'role'                  => 'receptionist',
            'permissions'           => ['members.view', 'expenses.view', 'members.delete'],
        ]);
        $response->assertSessionHasErrors('permissions');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Edit & Role Change Resets Permissions
    // ─────────────────────────────────────────────────────────────────────────

    public function test_admin_can_edit_staff_user_details_and_permissions(): void
    {
        $admin = $this->createAdmin();
        $receptionist = $this->createReceptionistUser(['name' => 'Original Name']);
        $receptionist->syncPermissions(['members.view']);

        $response = $this->actingAs($admin)->put(route('users.update', $receptionist), [
            'name'        => 'Updated Receptionist',
            'email'       => $receptionist->email,
            'role'        => 'receptionist',
            'permissions' => ['members.view', 'fees.collect'],
        ]);

        $response->assertRedirect(route('users.index'));

        $receptionist->refresh();
        $this->assertEquals('Updated Receptionist', $receptionist->name);
        $this->assertDatabaseHas('user_permissions', ['user_id' => $receptionist->id, 'permission' => 'fees.collect']);

        // Check ActivityLog recorded
        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $admin->id,
            'action'       => 'User Updated',
            'subject_type' => User::class,
            'subject_id'   => $receptionist->id,
        ]);
    }

    public function test_role_change_resets_permissions_and_manages_trainer_link(): void
    {
        $admin = $this->createAdmin();
        [$trainerUser, $trainer] = $this->createTrainerUser();
        $trainerUser->syncPermissions(['members.view', 'workouts.manage']);

        // 1. Changing Trainer -> Receptionist unlinks trainer record and resets permissions
        $response = $this->actingAs($admin)->put(route('users.update', $trainerUser), [
            'name'        => $trainerUser->name,
            'email'       => $trainerUser->email,
            'role'        => 'receptionist',
            'permissions' => ['members.view', 'fees.collect'],
        ]);
        $response->assertRedirect(route('users.index'));

        $trainerUser->refresh();
        $this->assertEquals('receptionist', $trainerUser->role);

        // Previous trainer record must now be unlinked
        $trainer->refresh();
        $this->assertNull($trainer->user_id);

        // Permissions should be reset to new role's selected permissions (and old trainer permissions removed)
        $this->assertDatabaseMissing('user_permissions', ['user_id' => $trainerUser->id, 'permission' => 'workouts.manage']);
        $this->assertDatabaseHas('user_permissions', ['user_id' => $trainerUser->id, 'permission' => 'fees.collect']);

        // 2. Changing Receptionist -> Trainer requires choosing an unlinked trainer
        $response = $this->actingAs($admin)->put(route('users.update', $trainerUser), [
            'name'        => $trainerUser->name,
            'email'       => $trainerUser->email,
            'role'        => 'trainer',
            // Missing trainer_id
            'permissions' => ['members.view'],
        ]);
        $response->assertSessionHasErrors('trainer_id');

        // Supply unlinked trainer
        $response = $this->actingAs($admin)->put(route('users.update', $trainerUser), [
            'name'        => $trainerUser->name,
            'email'       => $trainerUser->email,
            'role'        => 'trainer',
            'trainer_id'  => $trainer->id,
            'permissions' => ['members.view', 'workouts.manage'],
        ]);
        $response->assertRedirect(route('users.index'));

        $trainer->refresh();
        $this->assertEquals($trainerUser->id, $trainer->user_id);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Deactivation & Self-Protection Invariants
    // ─────────────────────────────────────────────────────────────────────────

    public function test_admin_cannot_deactivate_themselves(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->patch(route('users.toggle-status', $admin));
        $response->assertSessionHas('error');

        $admin->refresh();
        $this->assertTrue($admin->is_active);
    }

    public function test_admin_cannot_demote_themselves(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->put(route('users.update', $admin), [
            'name'  => $admin->name,
            'email' => $admin->email,
            'role'  => 'trainer',
        ]);

        $response->assertSessionHas('error');

        $admin->refresh();
        $this->assertEquals('admin', $admin->role);
    }

    public function test_admin_can_toggle_staff_active_status(): void
    {
        $admin = $this->createAdmin();
        $staff = $this->createReceptionistUser(['is_active' => true]);

        // Deactivate
        $response = $this->actingAs($admin)->patch(route('users.toggle-status', $staff));
        $response->assertRedirect(route('users.index'));

        $staff->refresh();
        $this->assertFalse($staff->is_active);

        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $admin->id,
            'action'       => 'User Deactivated',
            'subject_type' => User::class,
            'subject_id'   => $staff->id,
        ]);

        // Reactivate
        $response = $this->actingAs($admin)->patch(route('users.toggle-status', $staff));
        $response->assertRedirect(route('users.index'));

        $staff->refresh();
        $this->assertTrue($staff->is_active);

        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $admin->id,
            'action'       => 'User Activated',
            'subject_type' => User::class,
            'subject_id'   => $staff->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Scope 5: Lowercase check in ForgotPasswordController
    // ─────────────────────────────────────────────────────────────────────────

    public function test_forgot_password_case_insensitive_member_email_check(): void
    {
        // User created with uppercase synthetic email to simulate case-insensitive lookup
        $user = User::factory()->create([
            'role'      => 'member',
            'email'     => 'MEM-0001@MEMBER.WARMUP.LOCAL',
            'is_active' => true,
        ]);

        // Submit uppercase email
        $response = $this->post(route('password.email'), [
            'email' => 'MEM-0001@MEMBER.WARMUP.LOCAL',
        ]);

        $response->assertSessionHas('status');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'MEM-0001@MEMBER.WARMUP.LOCAL']);
        // Must not redirect to password.reset
        $this->assertStringNotContainsString(
            'reset-password',
            (string) $response->headers->get('Location', '')
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Scope 4: Sidebar Link
    // ─────────────────────────────────────────────────────────────────────────

    public function test_sidebar_displays_users_link_only_for_admin(): void
    {
        $admin = $this->createAdmin();
        [$trainerUser] = $this->createTrainerUser();

        // Admin sees the users link
        $response = $this->actingAs($admin)->get(route('dashboard'));
        $response->assertStatus(200);
        $response->assertSee(route('users.index'));

        // Trainer does not see the users link
        $response = $this->actingAs($trainerUser)->get(route('trainer.dashboard'));
        $response->assertStatus(200);
        $response->assertDontSee(route('users.index'));
    }
}
