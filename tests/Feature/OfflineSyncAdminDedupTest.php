<?php

namespace Tests\Feature;

use App\Models\FeePayment;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineSyncAdminDedupTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role'      => 'admin',
            'is_active' => true,
        ]);
    }

    private function createTrainer(): User
    {
        return User::factory()->create([
            'role'      => 'trainer',
            'is_active' => true,
        ]);
    }

    private function createReceptionist(): User
    {
        return User::factory()->create([
            'role'      => 'receptionist',
            'is_active' => true,
        ]);
    }

    private function createMemberUser(): User
    {
        return User::factory()->create([
            'role'      => 'member',
            'is_active' => true,
        ]);
    }

    private function createTestMembership(float $totalAmount = 3000): array
    {
        $plan = MembershipPlan::create([
            'name'          => 'Gold Plan',
            'duration_days' => 30,
            'price'         => $totalAmount,
        ]);

        $member = Member::create([
            'name'         => 'Test Member',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => $totalAmount,
            'paid_amount'        => 0,
            'remaining_amount'   => $totalAmount,
            'status'             => 'active',
        ]);

        return [$member, $membership];
    }

    public function test_route_guard_blocks_guests_and_non_admin_roles_from_offline_sync(): void
    {
        $endpoint = route('api.offline.sync');

        // Guests -> 401
        $this->postJson($endpoint, ['actions' => []])->assertUnauthorized();

        // Trainer -> 403
        $this->actingAs($this->createTrainer())
            ->postJson($endpoint, ['actions' => []])
            ->assertForbidden();

        // Receptionist -> 403
        $this->actingAs($this->createReceptionist())
            ->postJson($endpoint, ['actions' => []])
            ->assertForbidden();

        // Member -> 403
        $this->actingAs($this->createMemberUser())
            ->postJson($endpoint, ['actions' => []])
            ->assertForbidden();
    }

    public function test_admin_can_sync_valid_offline_fee_payment_batch(): void
    {
        $admin = $this->createAdmin();
        [$member, $membership] = $this->createTestMembership(3000);
        $mutationId = (string) Str::uuid();

        $response = $this->actingAs($admin)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'mutation_id'          => $mutationId,
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJson([
            'synced' => 1,
            'failed' => 0,
            'results' => [
                [
                    'type'   => 'fee_payment_create',
                    'status' => 'success',
                ],
            ],
        ]);

        $this->assertDatabaseHas('fee_payments', [
            'member_membership_id' => $membership->id,
            'amount_paid'          => 1000,
        ]);
        $this->assertEquals(1000, $membership->fresh()->paid_amount);
        $this->assertEquals(2000, $membership->fresh()->remaining_amount);
    }

    public function test_same_payload_sent_twice_with_same_mutation_id_creates_one_payment_and_one_balance_change(): void
    {
        $admin = $this->createAdmin();
        [$member, $membership] = $this->createTestMembership(3000);
        $mutationId = (string) Str::uuid();

        $payload = [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'mutation_id'          => $mutationId,
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ];

        // First sync
        $res1 = $this->actingAs($admin)->postJson(route('api.offline.sync'), $payload);
        $res1->assertOk();
        $res1->assertJsonPath('synced', 1);
        $res1->assertJsonPath('results.0.status', 'success');

        $this->assertEquals(1, FeePayment::where('member_membership_id', $membership->id)->count());
        $this->assertEquals(1000, $membership->fresh()->paid_amount);
        $this->assertEquals(2000, $membership->fresh()->remaining_amount);

        // Second sync with identical mutation_id (retry / duplicate sync)
        $res2 = $this->actingAs($admin)->postJson(route('api.offline.sync'), $payload);
        $res2->assertOk();
        $res2->assertJsonPath('synced', 1);
        $res2->assertJsonPath('results.0.status', 'success');

        // MUST NOT create duplicate payment or double-decrement balance
        $this->assertEquals(1, FeePayment::where('member_membership_id', $membership->id)->count());
        $this->assertEquals(1000, $membership->fresh()->paid_amount);
        $this->assertEquals(2000, $membership->fresh()->remaining_amount);
    }

    public function test_different_mutation_ids_create_two_payments_and_two_balance_changes(): void
    {
        $admin = $this->createAdmin();
        [$member, $membership] = $this->createTestMembership(3000);
        $mutationId1 = (string) Str::uuid();
        $mutationId2 = (string) Str::uuid();

        // First payment of 500
        $res1 = $this->actingAs($admin)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'mutation_id'          => $mutationId1,
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 500,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);
        $res1->assertOk();

        // Second payment of 700 with different mutation_id
        $res2 = $this->actingAs($admin)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'mutation_id'          => $mutationId2,
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 700,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);
        $res2->assertOk();

        $this->assertEquals(2, FeePayment::where('member_membership_id', $membership->id)->count());
        $this->assertEquals(1200, $membership->fresh()->paid_amount);
        $this->assertEquals(1800, $membership->fresh()->remaining_amount);
    }

    public function test_missing_mutation_id_still_works_as_legacy_queued_item(): void
    {
        $admin = $this->createAdmin();
        [$member, $membership] = $this->createTestMembership(3000);

        // Missing mutation_id entirely
        $response = $this->actingAs($admin)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 800,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('synced', 1);
        $response->assertJsonPath('results.0.status', 'success');

        $this->assertEquals(1, FeePayment::where('member_membership_id', $membership->id)->count());
        $this->assertEquals(800, $membership->fresh()->paid_amount);
        $this->assertEquals(2200, $membership->fresh()->remaining_amount);
    }

    public function test_failed_payment_does_not_record_mutation_id_so_corrected_retry_succeeds(): void
    {
        $admin = $this->createAdmin();
        [$member, $membership] = $this->createTestMembership(3000);
        $mutationId = (string) Str::uuid();

        // Attempt invalid payment exceeding remaining amount (e.g. 5000 when remaining is 3000)
        $failResponse = $this->actingAs($admin)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'mutation_id'          => $mutationId,
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 5000, // overpayment
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $failResponse->assertStatus(422);
        $failResponse->assertJsonPath('failed', 1);
        $failResponse->assertJsonPath('synced', 0);
        $this->assertEquals(0, FeePayment::where('member_membership_id', $membership->id)->count());

        // Verify synced_mutations does NOT record this failed mutation_id
        $this->assertDatabaseMissing('synced_mutations', [
            'mutation_id' => $mutationId,
        ]);

        // Retry with corrected amount (1500) and same mutation_id
        $retryResponse = $this->actingAs($admin)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'mutation_id'          => $mutationId,
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1500,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $retryResponse->assertOk();
        $retryResponse->assertJsonPath('synced', 1);
        $this->assertEquals(1, FeePayment::where('member_membership_id', $membership->id)->count());
        $this->assertEquals(1500, $membership->fresh()->paid_amount);
        $this->assertEquals(1500, $membership->fresh()->remaining_amount);
        $this->assertDatabaseHas('synced_mutations', [
            'mutation_id' => $mutationId,
            'action_type' => 'fee_payment_create',
        ]);
    }

    public function test_same_batch_containing_duplicate_mutation_id_creates_only_one_payment(): void
    {
        $admin = $this->createAdmin();
        [$member, $membership] = $this->createTestMembership(3000);
        $mutationId = (string) Str::uuid();

        $response = $this->actingAs($admin)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'mutation_id'          => $mutationId,
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'mutation_id'          => $mutationId,
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('synced', 2);
        $this->assertEquals(1, FeePayment::where('member_membership_id', $membership->id)->count());
        $this->assertEquals(1000, $membership->fresh()->paid_amount);
        $this->assertEquals(2000, $membership->fresh()->remaining_amount);
    }
}
