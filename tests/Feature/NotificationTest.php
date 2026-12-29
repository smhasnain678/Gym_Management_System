<?php

namespace Tests\Feature;

use App\Models\GymSetting;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Models\MembershipPlan;
use App\Models\Notification;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_dashboard_generates_expiry_notifications()
    {
        $plan = MembershipPlan::create(['name' => 'Test Plan', 'duration_days' => 30, 'price' => 1000, 'sort_order' => 1]);
        $member = Member::create(['name' => 'John Doe', 'phone' => '03001234567', 'gender' => 'male', 'joining_date' => today(), 'status' => 'active']);
        
        $membership = MemberMembership::create([
            'member_id' => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date' => today()->subDays(25),
            'end_date' => today()->addDays(5),
            'total_amount' => 1000,
            'paid_amount' => 1000,
            'remaining_amount' => 0,
            'status' => 'active',
        ]);

        $this->actingAs($this->user)
             ->get(route('dashboard'))
             ->assertStatus(200);

        $this->assertDatabaseHas('notifications', [
            'type' => 'membership_expiry',
            'notifiable_type' => MemberMembership::class,
            'notifiable_id' => $membership->id,
        ]);
    }

    public function test_dashboard_generates_pending_fee_notifications()
    {
        $plan = MembershipPlan::create(['name' => 'Test Plan', 'duration_days' => 30, 'price' => 1000, 'sort_order' => 1]);
        $member = Member::create(['name' => 'John Doe', 'phone' => '03001234567', 'gender' => 'male', 'joining_date' => today(), 'status' => 'active']);
        
        $membership = MemberMembership::create([
            'member_id' => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date' => today(),
            'end_date' => today()->addDays(30),
            'total_amount' => 1000,
            'paid_amount' => 500,
            'remaining_amount' => 500, // Pending fee
            'status' => 'active',
        ]);

        $this->actingAs($this->user)
             ->get(route('dashboard'))
             ->assertStatus(200);

        $this->assertDatabaseHas('notifications', [
            'type' => 'pending_fee',
            'notifiable_type' => MemberMembership::class,
            'notifiable_id' => $membership->id,
        ]);
    }

    public function test_notifications_can_be_marked_as_read()
    {
        $notification = Notification::create([
            'type' => 'membership_expiry',
            'notifiable_type' => MemberMembership::class,
            'notifiable_id' => 1,
            'title' => 'Test',
            'message' => 'Test msg',
            'is_read' => false,
        ]);

        $this->actingAs($this->user)
             ->post(route('notifications.mark-read', $notification))
             ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'is_read' => true,
        ]);
    }

    public function test_all_notifications_can_be_marked_as_read()
    {
        Notification::create([
            'type' => 'membership_expiry',
            'notifiable_type' => MemberMembership::class,
            'notifiable_id' => 1,
            'title' => 'Test1',
            'message' => 'Test msg1',
            'is_read' => false,
        ]);

        Notification::create([
            'type' => 'pending_fee',
            'notifiable_type' => MemberMembership::class,
            'notifiable_id' => 2,
            'title' => 'Test2',
            'message' => 'Test msg2',
            'is_read' => false,
        ]);

        $this->actingAs($this->user)
             ->post(route('notifications.mark-all-read'))
             ->assertRedirect();

        $this->assertDatabaseMissing('notifications', [
            'is_read' => false,
        ]);
    }

    private function createUnreadFeeNotification(string $memberName = 'Private Member'): Notification
    {
        return Notification::create([
            'type'            => 'pending_fee',
            'notifiable_type' => MemberMembership::class,
            'notifiable_id'   => 99,
            'title'           => 'Pending Fee Alert',
            'message'         => "{$memberName} has a pending fee of Rs. 2,500.00.",
            'is_read'         => false,
        ]);
    }

    private function createStaffWithPermissions(string $role, array $permissions = []): User
    {
        $user = User::factory()->create([
            'role'      => $role,
            'is_active' => true,
        ]);

        if ($role === 'trainer') {
            Trainer::create([
                'user_id'        => $user->id,
                'name'           => $user->name,
                'email'          => $user->email,
                'phone'          => '03001112233',
                'gender'         => 'male',
                'specialization' => 'Strength',
                'salary'         => 40000,
                'joining_date'   => now()->toDateString(),
                'is_active'      => true,
            ]);
        }

        foreach ($permissions as $permission) {
            $user->givePermission($permission);
        }

        return $user;
    }

    public function test_guests_are_redirected_on_web_notification_routes_and_rejected_on_api_route(): void
    {
        $notification = $this->createUnreadFeeNotification();

        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->post(route('notifications.mark-all-read'))->assertRedirect(route('login'));
        $this->post(route('notifications.mark-read', $notification))->assertRedirect(route('login'));

        $this->getJson(route('api.notifications.unread-count'))->assertUnauthorized();

        $fresh = $notification->fresh();
        $this->assertFalse($fresh->is_read);
        $this->assertNull($fresh->read_at);
    }

    public function test_non_admin_roles_receive_403_and_cannot_read_or_modify_notifications(): void
    {
        $notification = $this->createUnreadFeeNotification('Confidential Athlete');

        $actors = [
            $this->createStaffWithPermissions('trainer', ['members.view', 'attendance.view', 'workouts.manage']),
            $this->createStaffWithPermissions('receptionist', []),
            $this->createStaffWithPermissions('receptionist', ['members.view', 'fees.view', 'fees.collect']),
            User::factory()->create(['role' => 'member', 'is_active' => true]),
        ];

        foreach ($actors as $actor) {
            $indexResponse = $this->actingAs($actor)->get(route('notifications.index'));
            $indexResponse->assertStatus(403);
            $indexResponse->assertDontSee('Confidential Athlete');

            $this->actingAs($actor)
                ->getJson(route('api.notifications.unread-count'))
                ->assertStatus(403);

            $this->actingAs($actor)
                ->post(route('notifications.mark-read', $notification))
                ->assertStatus(403);

            $this->actingAs($actor)
                ->post(route('notifications.mark-all-read'))
                ->assertStatus(403);
        }

        $fresh = $notification->fresh();
        $this->assertFalse($fresh->is_read);
        $this->assertNull($fresh->read_at);
    }

    public function test_only_admin_dashboard_renders_notification_bell_badge_and_polling_script(): void
    {
        GymSetting::firstOrCreate([], [
            'gym_name'   => 'WarmUp Fitness',
            'owner_name' => 'Admin Owner',
            'currency'   => 'PKR',
        ]);

        $notification = $this->createUnreadFeeNotification('VIP Member');

        $adminResp = $this->actingAs($this->user)->get(route('dashboard'));
        $adminResp->assertStatus(200);
        $adminResp->assertSee(route('notifications.index'), false);
        $adminResp->assertSee('id="notification-badge"', false);
        $adminResp->assertSee('/api/notifications/unread-count', false);

        $this->actingAs($this->user)
            ->get(route('notifications.index'))
            ->assertStatus(200)
            ->assertSee('VIP Member');

        $this->actingAs($this->user)
            ->getJson(route('api.notifications.unread-count'))
            ->assertStatus(200)
            ->assertJson(['count' => 1]);

        $this->actingAs($this->user)
            ->post(route('notifications.mark-read', $notification))
            ->assertRedirect();

        $this->assertTrue($notification->fresh()->is_read);

        $trainer = $this->createStaffWithPermissions('trainer', ['members.view']);
        $receptionist = $this->createStaffWithPermissions('receptionist', ['members.view', 'fees.view']);
        $memberUser = User::factory()->create(['role' => 'member', 'is_active' => true]);

        foreach ([
            [$trainer, route('trainer.dashboard')],
            [$receptionist, route('staff.dashboard')],
            [$memberUser, route('member.dashboard')],
        ] as [$user, $dashboardUrl]) {
            $resp = $this->actingAs($user)->get($dashboardUrl);
            $resp->assertStatus(200);
            $resp->assertDontSee(route('notifications.index'), false);
            $resp->assertDontSee('id="notification-badge"', false);
            $resp->assertDontSee('/api/notifications/unread-count', false);
            $resp->assertDontSee('fetchNotificationCount', false);
        }
    }
}
