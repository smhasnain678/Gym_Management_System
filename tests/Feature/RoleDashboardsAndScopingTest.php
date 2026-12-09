<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\FeePayment;
use App\Models\GymSetting;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\MemberMembership;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleDashboardsAndScopingTest extends TestCase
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

    private function createTrainerUser(array $permissions = ['members.view', 'attendance.view', 'attendance.add']): array
    {
        $user = User::factory()->create([
            'role'      => 'trainer',
            'is_active' => true,
        ]);

        $trainer = Trainer::create([
            'user_id'        => $user->id,
            'name'           => $user->name,
            'email'          => $user->email,
            'phone'          => '03001112233',
            'gender'         => 'male',
            'specialization' => 'Fitness Coach',
            'salary'         => 50000,
            'joining_date'   => now()->toDateString(),
            'is_active'      => true,
        ]);

        foreach ($permissions as $perm) {
            $user->givePermission($perm);
        }

        return [$user, $trainer];
    }

    private function createReceptionistUser(array $permissions = [
        'members.view',
        'members.create',
        'members.edit',
        'attendance.view',
        'attendance.add',
        'fees.view',
        'fees.collect',
    ]): User {
        $user = User::factory()->create([
            'role'      => 'receptionist',
            'is_active' => true,
        ]);

        foreach ($permissions as $perm) {
            $user->givePermission($perm);
        }

        return $user;
    }

    private function createMemberWithUser(array $memberAttributes = []): array
    {
        $member = Member::create(array_merge([
            'name'         => 'Test Member',
            'email'        => 'athlete@example.com',
            'phone'        => '03009998877',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ], $memberAttributes));

        $user = User::factory()->create([
            'role'      => 'member',
            'email'     => strtolower($member->code) . '@member.warmup.local',
            'is_active' => true,
        ]);

        $member->update(['user_id' => $user->id]);

        return [$user, $member];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 1. Trainer 403 on unassigned member
    // ─────────────────────────────────────────────────────────────────────────

    public function test_trainer_cannot_view_unassigned_member_returns_403(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser();
        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Athlete',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $unassignedMember = Member::create([
            'trainer_id'   => null,
            'name'         => 'Unassigned Athlete',
            'phone'        => '03007654321',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        // Assigned member: 200
        $this->actingAs($trainerUser)->get(route('members.show', $assignedMember))->assertStatus(200);

        // Unassigned member: 403
        $this->actingAs($trainerUser)->get(route('members.show', $unassignedMember))->assertStatus(403);
    }

    public function test_trainer_cannot_mark_attendance_for_unassigned_member_returns_403(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser();
        $unassignedMember = Member::create([
            'trainer_id'   => null,
            'name'         => 'Unassigned Athlete',
            'phone'        => '03007654321',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->post(route('attendances.store'), [
            'member_id' => $unassignedMember->id,
            'date'      => now()->toDateString(),
            'status'    => 'present',
        ]);

        $response->assertStatus(403);
    }

    public function test_trainer_can_mark_attendance_for_assigned_member(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser();
        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Athlete',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->post(route('attendances.store'), [
            'member_id' => $assignedMember->id,
            'date'      => now()->toDateString(),
            'status'    => 'present',
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('attendances', [
            'member_id' => $assignedMember->id,
            'status'    => 'present',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. Trainer list scoping
    // ─────────────────────────────────────────────────────────────────────────

    public function test_trainer_members_list_is_scoped_to_assigned_members(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser();

        $assigned = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned John',
            'phone'        => '03001111111',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $unassigned = Member::create([
            'trainer_id'   => null,
            'name'         => 'Unassigned Jane',
            'phone'        => '03002222222',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->get(route('members.index'));
        $response->assertStatus(200);
        $response->assertSee('Assigned John');
        $response->assertDontSee('Unassigned Jane');
    }

    public function test_trainer_daily_attendance_is_scoped_to_assigned_members(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser();

        $assigned = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned John',
            'phone'        => '03001111111',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $unassigned = Member::create([
            'trainer_id'   => null,
            'name'         => 'Unassigned Jane',
            'phone'        => '03002222222',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->get(route('attendances.index'));
        $response->assertStatus(200);
        $response->assertSee('Assigned John');
        $response->assertDontSee('Unassigned Jane');
    }

    public function test_trainer_search_is_scoped_to_assigned_members(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser();

        $assigned = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Zack Assigned',
            'phone'        => '03001111111',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $unassigned = Member::create([
            'trainer_id'   => null,
            'name'         => 'Zack Other',
            'phone'        => '03002222222',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->getJson(route('api.search', ['q' => 'Zack']));
        $response->assertStatus(200);
        $members = $response->json('members');
        $this->assertCount(1, $members);
        $this->assertEquals('Zack Assigned', $members[0]['name']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. Receptionist cannot reach expenses / reports / settings / users / activity logs
    // ─────────────────────────────────────────────────────────────────────────

    public function test_receptionist_cannot_access_expenses_reports_settings_users_activity_logs(): void
    {
        $receptionist = $this->createReceptionistUser();

        $adminOnlyRoutes = [
            route('expenses.index'),
            route('reports.index'),
            route('settings.index'),
            route('users.index'),
            route('activity-logs.index'),
            route('settings.backup.download'),
            route('membership-plans.index'),
            route('trainers.index'),
        ];

        foreach ($adminOnlyRoutes as $url) {
            $response = $this->actingAs($receptionist)->get($url);
            $response->assertStatus(403);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. Receptionist cannot delete member or edit receipts
    // ─────────────────────────────────────────────────────────────────────────

    public function test_receptionist_cannot_delete_member(): void
    {
        $receptionist = $this->createReceptionistUser();
        $member = Member::create([
            'name'         => 'Protected Member',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($receptionist)->delete(route('members.destroy', $member));
        $response->assertStatus(403);
        $this->assertNull(Member::find($member->id)->deleted_at);
    }

    public function test_receptionist_can_view_and_create_and_edit_members_with_permissions(): void
    {
        $receptionist = $this->createReceptionistUser();

        // 1. View members index
        $this->actingAs($receptionist)->get(route('members.index'))->assertStatus(200);

        // 2. View member create form
        $this->actingAs($receptionist)->get(route('members.create'))->assertStatus(200);

        // 3. Store member
        $response = $this->actingAs($receptionist)->post(route('members.store'), [
            'name'         => 'New Reception Member',
            'phone'        => '03009988776',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $response->assertRedirect();
        $newMember = Member::where('name', 'New Reception Member')->first();
        $this->assertNotNull($newMember);

        // 4. Edit member
        $this->actingAs($receptionist)->get(route('members.edit', $newMember))->assertStatus(200);

        $updateResponse = $this->actingAs($receptionist)->put(route('members.update', $newMember), [
            'name'         => 'Updated Reception Member',
            'phone'        => '03009988776',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $updateResponse->assertRedirect();
        $this->assertEquals('Updated Reception Member', $newMember->fresh()->name);
    }

    public function test_member_controller_accepts_trainer_id_on_store_and_update(): void
    {
        $admin = $this->createAdmin();
        [, $trainer] = $this->createTrainerUser();

        // Store with trainer_id
        $response = $this->actingAs($admin)->post(route('members.store'), [
            'name'         => 'Member with Trainer',
            'phone'        => '03001239999',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
            'trainer_id'   => $trainer->id,
        ]);
        $response->assertRedirect();

        $member = Member::where('name', 'Member with Trainer')->first();
        $this->assertNotNull($member);
        $this->assertEquals($trainer->id, $member->trainer_id);

        // Update with another trainer_id or null
        $this->actingAs($admin)->put(route('members.update', $member), [
            'name'         => 'Member without Trainer',
            'phone'        => '03001239999',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
            'trainer_id'   => null,
        ]);
        $this->assertNull($member->fresh()->trainer_id);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 5. Member sees only own data and gets 403 on another member
    // ─────────────────────────────────────────────────────────────────────────

    public function test_member_cannot_access_staff_pages_and_gets_403(): void
    {
        [$memberUser, $member] = $this->createMemberWithUser();

        $staffUrls = [
            route('members.index'),
            route('members.show', $member),
            route('attendances.index'),
            route('fees.index'),
            route('api.search', ['q' => 'test']),
        ];

        foreach ($staffUrls as $url) {
            $this->actingAs($memberUser)->get($url)->assertStatus(403);
        }
    }

    public function test_member_can_view_own_receipt_but_gets_403_on_other_receipt(): void
    {
        [$memberUser1, $member1] = $this->createMemberWithUser();
        [$memberUser2, $member2] = $this->createMemberWithUser();

        $plan = MembershipPlan::create([
            'name'          => 'Basic',
            'duration_days' => 30,
            'price'         => 3000,
            'is_active'     => true,
        ]);

        $membership1 = MemberMembership::create([
            'member_id'          => $member1->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 3000,
            'paid_amount'        => 3000,
            'remaining_amount'   => 0,
            'status'             => 'active',
        ]);

        $payment1 = FeePayment::create([
            'member_id'            => $member1->id,
            'member_membership_id' => $membership1->id,
            'amount_paid'          => 3000,
            'payment_date'         => now()->toDateString(),
            'payment_method'       => 'cash',
        ]);

        // Member 1 can view own receipt
        $this->actingAs($memberUser1)->get(route('fees.receipt', $payment1))->assertStatus(200);

        // Member 2 cannot view Member 1's receipt
        $this->actingAs($memberUser2)->get(route('fees.receipt', $payment1))->assertStatus(403);
    }

    public function test_member_dashboard_shows_own_membership_attendance_payments_balance(): void
    {
        [$memberUser, $member] = $this->createMemberWithUser();

        $plan = MembershipPlan::create([
            'name'          => 'Gold Yearly',
            'duration_days' => 365,
            'price'         => 25000,
            'is_active'     => true,
        ]);

        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(365)->toDateString(),
            'total_amount'       => 25000,
            'paid_amount'        => 20000,
            'remaining_amount'   => 5000,
            'status'             => 'active',
        ]);

        FeePayment::create([
            'member_id'            => $member->id,
            'member_membership_id' => $membership->id,
            'amount_paid'          => 20000,
            'payment_date'         => now()->toDateString(),
            'payment_method'       => 'cash',
        ]);

        Attendance::create([
            'member_id' => $member->id,
            'date'      => now()->toDateString(),
            'status'    => 'present',
        ]);

        $response = $this->actingAs($memberUser)->get(route('member.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Gold Yearly');
        $response->assertSee('5,000'); // Due balance
        $response->assertSee(now()->format('Y-m-d')); // Attendance date
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 6. Permission off = 403
    // ─────────────────────────────────────────────────────────────────────────

    public function test_user_with_permission_revoked_gets_403(): void
    {
        // Receptionist without fees.view permission
        $receptionist = $this->createReceptionistUser(['members.view']);

        $this->actingAs($receptionist)->get(route('fees.index'))->assertStatus(403);
        $this->actingAs($receptionist)->get(route('attendances.index'))->assertStatus(403);
        $this->actingAs($receptionist)->get(route('members.create'))->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 7. Sidebar per role
    // ─────────────────────────────────────────────────────────────────────────

    public function test_sidebar_renders_correct_links_for_admin(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->get(route('dashboard'));
        $response->assertStatus(200);
        $response->assertSee(route('dashboard'));
        $response->assertSee(route('membership-plans.index'));
        $response->assertSee(route('members.index'));
        $response->assertSee(route('trainers.index'));
        $response->assertSee(route('attendances.index'));
        $response->assertSee(route('fees.index'));
        $response->assertSee(route('expenses.index'));
        $response->assertSee(route('reports.index'));
        $response->assertSee(route('users.index'));
        $response->assertSee(route('settings.index'));
        $response->assertSee(route('activity-logs.index'));
    }

    public function test_sidebar_renders_correct_links_for_trainer(): void
    {
        [$trainerUser] = $this->createTrainerUser(['members.view', 'attendance.view']);

        $response = $this->actingAs($trainerUser)->get(route('trainer.dashboard'));
        $response->assertStatus(200);
        $response->assertSee(route('trainer.dashboard'));
        $response->assertSee(route('members.index'));
        $response->assertSee(route('attendances.index'));

        // Prohibited links
        $response->assertDontSee(route('membership-plans.index'));
        $response->assertDontSee(route('trainers.index'));
        $response->assertDontSee(route('fees.index'));
        $response->assertDontSee(route('expenses.index'));
        $response->assertDontSee(route('reports.index'));
        $response->assertDontSee(route('users.index'));
        $response->assertDontSee(route('settings.index'));
        $response->assertDontSee(route('activity-logs.index'));
    }

    public function test_sidebar_renders_correct_links_for_receptionist(): void
    {
        $receptionist = $this->createReceptionistUser([
            'members.view', 'attendance.view', 'fees.view',
        ]);

        $response = $this->actingAs($receptionist)->get(route('staff.dashboard'));
        $response->assertStatus(200);
        $response->assertSee(route('staff.dashboard'));
        $response->assertSee(route('members.index'));
        $response->assertSee(route('attendances.index'));
        $response->assertSee(route('fees.index'));

        // Prohibited links
        $response->assertDontSee(route('membership-plans.index'));
        $response->assertDontSee(route('trainers.index'));
        $response->assertDontSee(route('expenses.index'));
        $response->assertDontSee(route('reports.index'));
        $response->assertDontSee(route('users.index'));
        $response->assertDontSee(route('settings.index'));
        $response->assertDontSee(route('activity-logs.index'));
    }

    public function test_sidebar_renders_correct_links_for_member(): void
    {
        [$memberUser] = $this->createMemberWithUser();

        $response = $this->actingAs($memberUser)->get(route('member.dashboard'));
        $response->assertStatus(200);
        $response->assertSee(route('member.dashboard'));
        $response->assertSee(route('profile.edit'));

        // All staff and admin links must NOT appear
        $response->assertDontSee(route('membership-plans.index'));
        $response->assertDontSee(route('members.index'));
        $response->assertDontSee(route('trainers.index'));
        $response->assertDontSee(route('attendances.index'));
        $response->assertDontSee(route('fees.index'));
        $response->assertDontSee(route('expenses.index'));
        $response->assertDontSee(route('reports.index'));
        $response->assertDontSee(route('users.index'));
        $response->assertDontSee(route('settings.index'));
        $response->assertDontSee(route('activity-logs.index'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 8. Dashboards & Temporary Password Banner
    // ─────────────────────────────────────────────────────────────────────────

    public function test_temporary_password_banner_is_displayed_on_dashboard(): void
    {
        $receptionist = $this->createReceptionistUser();

        $response = $this->actingAs($receptionist)
            ->withSession(['temporary_password' => true])
            ->get(route('staff.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('You are using a temporary password. Click here to change it in your Profile.');
    }

    public function test_trainer_dashboard_shows_assigned_metrics_and_quick_actions(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser();

        Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Alpha',
            'phone'        => '03001111111',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->get(route('trainer.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Assigned Members');
        $response->assertSee(route('attendances.index'));
        $response->assertSee(route('members.index'));
    }

    public function test_receptionist_dashboard_shows_desk_metrics_no_revenue_or_expenses(): void
    {
        $receptionist = $this->createReceptionistUser();

        $response = $this->actingAs($receptionist)->get(route('staff.dashboard'));

        $response->assertStatus(200);
        $response->assertSee("Today's Check-ins");
        $response->assertSee("Active Members");
        $response->assertSee("Pending Fees");

        // Strictly NO revenue or expense figures
        $response->assertDontSee('Monthly Revenue');
        $response->assertDontSee('Monthly Expenses');
        $response->assertDontSee('Net Profit');
    }

    /**
     * Assert section card headers use theme-mapped classes rather than fixed light styles or light-on-light contrast.
     */
    private function assertThemeAwareCardHeaders(string $html, int $minHeaderCount = 1): void
    {
        $this->assertDoesNotMatchRegularExpression('/background-color:\s*#(?:f8fafc|f9fafb|fff(?:fff)?)/i', $html);
        $this->assertDoesNotMatchRegularExpression(
            '/<div[^>]*class="[^"]*(?:\bbg-white\b|\bbg-gray-50\b)[^"]*\btext-white\b|<h[1-6][^>]*class="[^"]*\btext-white\b/',
            $html
        );

        $matches = preg_match_all(
            '/<div[^>]*class="[^"]*\bbg-gray-50\b[^"]*\bborder-b\b[^"]*"[^>]*>\s*<h3[^>]*class="[^"]*\btext-gray-900\b[^"]*"/',
            $html
        );
        $this->assertGreaterThanOrEqual($minHeaderCount, $matches);
    }

    public function test_member_dashboard_renders_section_titles_with_theme_aware_card_headers(): void
    {
        GymSetting::first()->update(['theme' => 'dark']);
        [$memberUser] = $this->createMemberWithUser();

        $response = $this->actingAs($memberUser)->get(route('member.dashboard'));
        $response->assertStatus(200);
        $response->assertSee('data-theme="dark"', false);

        foreach ([
            'Recent Check-ins',
            'Fee Payments & Receipts',
            'Active Workout Routine',
            'Active Diet Schedule',
        ] as $title) {
            $response->assertSee($title);
        }

        $this->assertThemeAwareCardHeaders($response->getContent(), 4);
    }

    public function test_member_dashboard_renders_section_titles_in_light_theme_with_theme_aware_card_headers(): void
    {
        GymSetting::first()->update(['theme' => 'light']);
        [$memberUser] = $this->createMemberWithUser();

        $response = $this->actingAs($memberUser)->get(route('member.dashboard'));
        $response->assertStatus(200);
        $response->assertSee('data-theme="light"', false);

        foreach ([
            'Recent Check-ins',
            'Fee Payments & Receipts',
            'Active Workout Routine',
            'Active Diet Schedule',
        ] as $title) {
            $response->assertSee($title);
        }

        $this->assertThemeAwareCardHeaders($response->getContent(), 4);
    }

    public function test_trainer_staff_dashboards_and_member_details_use_theme_aware_card_headers(): void
    {
        GymSetting::first()->update(['theme' => 'dark']);
        $admin = $this->createAdmin();
        [$trainerUser] = $this->createTrainerUser();
        $receptionist = $this->createReceptionistUser();
        [, $member] = $this->createMemberWithUser();

        foreach ([
            [$trainerUser, route('trainer.dashboard'), ['Recent Assigned Members'], 1],
            [$receptionist, route('staff.dashboard'), ["Today's Recent Check-ins"], 1],
            [$admin, route('members.show', $member), ['Member Portal Account', 'Current Membership', 'Workout Plans', 'Diet & Nutrition Plans'], 3],
        ] as [$user, $url, $titles, $minHeaders]) {
            $response = $this->actingAs($user)->get($url);
            $response->assertStatus(200);

            foreach ($titles as $title) {
                $response->assertSee($title);
            }

            $this->assertThemeAwareCardHeaders($response->getContent(), $minHeaders);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 9. Trainer receipt scoping
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Helper: create a FeePayment for the given member.
     */
    private function createPaymentForMember(Member $member): FeePayment
    {
        $plan = MembershipPlan::create([
            'name'          => 'Receipt Plan',
            'duration_days' => 30,
            'price'         => 2000,
            'is_active'     => true,
        ]);

        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 2000,
            'paid_amount'        => 2000,
            'remaining_amount'   => 0,
            'status'             => 'active',
        ]);

        return FeePayment::create([
            'member_id'            => $member->id,
            'member_membership_id' => $membership->id,
            'amount_paid'          => 2000,
            'payment_date'         => now()->toDateString(),
            'payment_method'       => 'cash',
        ]);
    }

    public function test_trainer_can_view_receipt_for_assigned_member(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser();

        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Fee Member',
            'phone'        => '03001234501',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $payment = $this->createPaymentForMember($assignedMember);

        $this->actingAs($trainerUser)
            ->get(route('fees.receipt', $payment))
            ->assertStatus(200);
    }

    public function test_trainer_cannot_view_receipt_for_unassigned_member(): void
    {
        [$trainerUser] = $this->createTrainerUser();

        $unassignedMember = Member::create([
            'trainer_id'   => null,
            'name'         => 'Unassigned Fee Member',
            'phone'        => '03009876501',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $payment = $this->createPaymentForMember($unassignedMember);

        $this->actingAs($trainerUser)
            ->get(route('fees.receipt', $payment))
            ->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 10. Temporary password banner lifecycle
    // ─────────────────────────────────────────────────────────────────────────

    public function test_temporary_password_banner_is_absent_without_session_flag(): void
    {
        // Fresh login with no temporary_password session key → banner must not appear.
        $receptionist = $this->createReceptionistUser();

        $response = $this->actingAs($receptionist)
            ->get(route('staff.dashboard'));

        $response->assertStatus(200);
        $response->assertDontSee('You are using a temporary password.');
    }

    public function test_temporary_password_banner_is_absent_after_page_reload(): void
    {
        // The banner is driven by a plain persistent session key ('temporary_password'),
        // NOT a Laravel flash() value — so it does NOT auto-expire after one request.
        // A genuine two-consecutive-request test must therefore:
        //   Request 1 — set the key → banner present.
        //   Request 2 — explicitly remove the key (flushSession) → banner absent.
        //
        // NOTE: withSession([]) is a no-op (it iterates zero keys and changes nothing),
        // so it cannot be used to clear the session between requests.
        $receptionist = $this->createReceptionistUser();

        // Request 1: banner visible when session key is present.
        $this->actingAs($receptionist)
            ->withSession(['temporary_password' => true])
            ->get(route('staff.dashboard'))
            ->assertStatus(200)
            ->assertSee('You are using a temporary password. Click here to change it in your Profile.');

        // Simulate the user dismissing the banner / the admin clearing the flag:
        // remove the persistent session key before the next request.
        $this->app['session']->forget('temporary_password');
        $this->app['session']->forget('is_temporary_password');

        // Request 2: same authenticated user, same session, key now removed → banner absent.
        $this->actingAs($receptionist)
            ->get(route('staff.dashboard'))
            ->assertStatus(200)
            ->assertDontSee('You are using a temporary password.');
    }

    public function test_temporary_password_banner_absent_after_password_change(): void
    {
        // After updatePassword the session is invalidated (Auth::logout + invalidate).
        // A subsequent request authenticated with the user (but no temp-password session)
        // must not show the banner.
        $user = User::factory()->create([
            'role'      => 'receptionist',
            'password'  => bcrypt('OldPassword1!'),
            'is_active' => true,
        ]);
        // Give the receptionist the minimum permissions so the dashboard is reachable.
        $user->givePermission('members.view');

        // Simulate the POST to update-password (session will be invalidated server-side).
        $this->actingAs($user)
            ->withSession(['temporary_password' => true])
            ->put(route('profile.password'), [
                'current_password'      => 'OldPassword1!',
                'password'              => 'NewPassword1!',
                'password_confirmation' => 'NewPassword1!',
            ])
            ->assertRedirect(route('login'));

        // After logout, re-authenticate with fresh session (no temp flag).
        $response = $this->actingAs($user)
            ->get(route('staff.dashboard'));

        $response->assertStatus(200);
        $response->assertDontSee('You are using a temporary password.');
    }
}

