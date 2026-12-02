<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): User
    {
        return User::factory()->create([
            'name'     => 'Test Owner',
            'email'    => 'owner@warmup.test',
            'password' => bcrypt('password123'),
            'phone'    => '03001234567',
        ]);
    }

    // -----------------------------------------------------------------------
    // Profile Page
    // -----------------------------------------------------------------------

    public function test_profile_page_loads_for_authenticated_user(): void
    {
        $user = $this->createOwner();
        $response = $this->actingAs($user)->get(route('profile.edit'));
        $response->assertStatus(200);
        $response->assertViewIs('profile.edit');
        $response->assertSee($user->name);
        $response->assertSee($user->email);
    }

    // -----------------------------------------------------------------------
    // Profile Update
    // -----------------------------------------------------------------------

    public function test_owner_can_update_name_and_phone(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->patch(route('profile.update'), [
            'name'  => 'Updated Owner Name',
            'email' => 'owner@warmup.test',
            'phone' => '03009876543',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', __('Your profile has been updated successfully.'));

        $this->assertDatabaseHas('users', [
            'id'    => $user->id,
            'name'  => 'Updated Owner Name',
            'phone' => '03009876543',
        ]);
    }

    public function test_profile_update_rejects_phone_exceeding_max_length(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->patch(route('profile.update'), [
            'name'  => 'Updated Owner Name',
            'email' => 'owner@warmup.test',
            'phone' => str_repeat('1', 21), // Exceeds max 20 characters
        ]);

        $response->assertSessionHasErrors('phone', null, 'updateProfile');
    }

    public function test_profile_update_accepts_valid_phone_formats(): void
    {
        $user = $this->createOwner();

        $validPhones = [
            '03423412876',
            '0342-3412876',
            '+923423412876'
        ];

        foreach ($validPhones as $phone) {
            $response = $this->actingAs($user)->patch(route('profile.update'), [
                'name'  => 'Updated Owner Name',
                'email' => 'owner@warmup.test',
                'phone' => $phone,
            ]);

            $response->assertSessionHasNoErrors();
            $this->assertDatabaseHas('users', ['phone' => $phone]);
        }
    }

    public function test_profile_update_requires_name(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->patch(route('profile.update'), [
            'name'  => '',
            'email' => 'owner@warmup.test',
        ]);

        $response->assertSessionHasErrors('name', null, 'updateProfile');
    }

    public function test_profile_update_requires_valid_email(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->patch(route('profile.update'), [
            'name'  => 'Test Owner',
            'email' => 'not-an-email',
        ]);

        $response->assertSessionHasErrors('email', null, 'updateProfile');
    }

    // -----------------------------------------------------------------------
    // Password Change
    // -----------------------------------------------------------------------

    public function test_owner_can_change_password(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->put(route('profile.password'), [
            'current_password'      => 'password123',
            'password'              => 'newpassword456',
            'password_confirmation' => 'newpassword456',
        ]);

        // After password change, user is logged out and redirected to login
        $response->assertRedirect(route('login'));
        $this->assertGuest();

        $user->refresh();
        $this->assertTrue(Hash::check('newpassword456', $user->password));
    }

    public function test_password_change_fails_with_wrong_current_password(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->put(route('profile.password'), [
            'current_password'      => 'wrongpassword',
            'password'              => 'newpassword456',
            'password_confirmation' => 'newpassword456',
        ]);

        $response->assertSessionHasErrors('current_password', null, 'updatePassword');
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_change_requires_confirmation_match(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->put(route('profile.password'), [
            'current_password'      => 'password123',
            'password'              => 'newpassword456',
            'password_confirmation' => 'doesnotmatch',
        ]);

        $response->assertSessionHasErrors('password', null, 'updatePassword');
    }

    public function test_password_change_requires_minimum_length(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->put(route('profile.password'), [
            'current_password'      => 'password123',
            'password'              => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertSessionHasErrors('password', null, 'updatePassword');
    }

    // -----------------------------------------------------------------------
    // Member Synthetic Email Protection
    // -----------------------------------------------------------------------

    public function test_member_cannot_change_synthetic_email_via_profile(): void
    {
        $syntheticEmail = 'mem-0055@member.warmup.local';
        $memberUser = User::factory()->create([
            'name'      => 'Portal Member',
            'email'     => $syntheticEmail,
            'role'      => 'member',
            'phone'     => '03001112233',
            'is_active' => true,
        ]);

        $response = $this->actingAs($memberUser)->patch(route('profile.update'), [
            'name'  => 'Updated Member Name',
            'email' => 'custom@example.com',
            'phone' => '03005556677',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $memberUser->refresh();
        $this->assertEquals($syntheticEmail, $memberUser->email);
        $this->assertEquals('Updated Member Name', $memberUser->name);
        $this->assertEquals('03005556677', $memberUser->phone);
    }

    public function test_member_can_update_name_and_phone_without_email_field(): void
    {
        $syntheticEmail = 'mem-0056@member.warmup.local';
        $memberUser = User::factory()->create([
            'name'      => 'Portal Member Two',
            'email'     => $syntheticEmail,
            'role'      => 'member',
            'phone'     => '03001112244',
            'is_active' => true,
        ]);

        $response = $this->actingAs($memberUser)->patch(route('profile.update'), [
            'name'  => 'Renamed Member Two',
            'phone' => '03007778899',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $memberUser->refresh();
        $this->assertEquals($syntheticEmail, $memberUser->email);
        $this->assertEquals('Renamed Member Two', $memberUser->name);
        $this->assertEquals('03007778899', $memberUser->phone);
    }
}
