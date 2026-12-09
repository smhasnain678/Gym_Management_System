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

    private function createTrainer(array $permissions = []): User
    {
        $user = User::factory()->create([
            'role'      => 'trainer',
            'is_active' => true,
        ]);

        foreach ($permissions as $permission) {
            $user->givePermission($permission);
        }

        return $user;
    }

    private function createReceptionist(array $permissions = [], bool $isActive = true): User
    {
        $user = User::factory()->create([
            'role'      => 'receptionist',
            'is_active' => $isActive,
        ]);

        foreach ($permissions as $permission) {
            $user->givePermission($permission);
        }

        return $user;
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

    /**
     * Helper: build a fee_payment_create sync action payload.
     */
    private function makeFeePaymentAction(
        Member $member,
        MemberMembership $membership,
        float $amountPaid = 1000,
        ?string $mutationId = null
    ): array {
        return [
            'type' => 'fee_payment_create',
            'data' => array_filter([
                'mutation_id'          => $mutationId,
                'member_id'            => $member->id,
                'member_membership_id' => $membership->id,
                'amount_paid'          => $amountPaid,
                'payment_date'         => now()->toDateString(),
                'payment_method'       => 'cash',
            ], fn ($v) => $v !== null),
        ];
    }

    public function test_authorized_receptionist_with_fees_collect_can_sync_offline_fee_payment(): void
    {
        $receptionist = $this->createReceptionist(['fees.view', 'fees.collect']);
        [$member, $membership] = $this->createTestMembership(3000);
        $mutationId = (string) Str::uuid();

        $response = $this->actingAs($receptionist)->postJson(route('api.offline.sync'), [
            'actions' => [
                $this->makeFeePaymentAction($member, $membership, 1200, $mutationId),
            ],
        ]);

        $response->assertOk();
        $response->assertJson([
            'synced'    => 1,
            'failed'    => 0,
            'conflicts' => 0,
            'results'   => [
                [
                    'type'   => 'fee_payment_create',
                    'status' => 'success',
                ],
            ],
        ]);

        $this->assertDatabaseHas('fee_payments', [
            'member_id'            => $member->id,
            'member_membership_id' => $membership->id,
            'amount_paid'          => 1200,
            'receipt_number'       => null,
        ]);
        $this->assertEquals(1200, (float) $membership->fresh()->paid_amount);
        $this->assertEquals(1800, (float) $membership->fresh()->remaining_amount);

        $this->assertDatabaseHas('synced_mutations', [
            'mutation_id' => $mutationId,
            'user_id'     => $receptionist->id,
            'action_type' => 'fee_payment_create',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $receptionist->id,
            'action'  => 'Fee Received',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $receptionist->id,
            'action'  => 'Offline Sync',
        ]);
    }

    public function test_receptionist_duplicate_offline_fee_payment_sync_does_not_create_duplicate_payment(): void
    {
        $receptionist = $this->createReceptionist(['fees.collect']);
        [$member, $membership] = $this->createTestMembership(3000);
        $mutationId = (string) Str::uuid();

        $payload = [
            'actions' => [
                $this->makeFeePaymentAction($member, $membership, 1000, $mutationId),
            ],
        ];

        $first = $this->actingAs($receptionist)->postJson(route('api.offline.sync'), $payload);
        $first->assertOk();
        $first->assertJsonPath('synced', 1);

        // Retry of the exact same queued mutation_id
        $second = $this->actingAs($receptionist)->postJson(route('api.offline.sync'), $payload);
        $second->assertOk();
        $second->assertJsonPath('synced', 1);

        // Also simulate duplicate mutation_id within one batch
        $batchDup = $this->actingAs($receptionist)->postJson(route('api.offline.sync'), [
            'actions' => [
                $this->makeFeePaymentAction($member, $membership, 1000, $mutationId),
                $this->makeFeePaymentAction($member, $membership, 1000, $mutationId),
            ],
        ]);
        $batchDup->assertOk();
        $batchDup->assertJsonPath('synced', 2);

        $this->assertEquals(1, FeePayment::where('member_membership_id', $membership->id)->count());
        $this->assertEquals(1000, (float) $membership->fresh()->paid_amount);
        $this->assertEquals(2000, (float) $membership->fresh()->remaining_amount);
    }

    public function test_unauthorized_roles_and_receptionists_without_fees_collect_are_blocked_from_offline_fee_sync(): void
    {
        [$member, $membership] = $this->createTestMembership(3000);
        $action = $this->makeFeePaymentAction($member, $membership, 500, (string) Str::uuid());

        $unauthorizedUsers = [
            $this->createReceptionist([]),
            $this->createReceptionist(['members.view', 'attendance.add', 'fees.view']),
            $this->createReceptionist(['fees.collect'], false),
            $this->createTrainer(['members.view', 'attendance.add']),
            $this->createMemberUser(),
        ];

        foreach ($unauthorizedUsers as $user) {
            $this->actingAs($user)
                ->postJson(route('api.offline.sync'), ['actions' => [$action]])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('fee_payments', 0);
        $this->assertEquals(0, (float) $membership->fresh()->paid_amount);
    }

    public function test_authorized_receptionist_cannot_sync_unrelated_or_admin_offline_actions(): void
    {
        $receptionist = $this->createReceptionist([
            'members.view',
            'members.create',
            'members.edit',
            'attendance.add',
            'fees.view',
            'fees.collect',
        ]);
        [$member, $membership] = $this->createTestMembership(3000);

        $disallowedActions = [
            ['type' => 'member_create', 'data' => ['name' => 'Blocked', 'phone' => '03009990001', 'gender' => 'male']],
            ['type' => 'member_update', 'data' => ['id' => $member->id, 'client_updated_at' => now()->toIso8601String(), 'name' => 'Hacked']],
            ['type' => 'member_delete', 'data' => ['id' => $member->id]],
            ['type' => 'trainer_create', 'data' => ['name' => 'Rogue', 'phone' => '03009990002', 'gender' => 'male', 'joining_date' => now()->toDateString()]],
            ['type' => 'trainer_update', 'data' => ['id' => 1, 'client_updated_at' => now()->toIso8601String(), 'salary' => 99999]],
            ['type' => 'attendance_create', 'data' => ['member_id' => $member->id, 'date' => now()->toDateString()]],
            ['type' => 'expense_create', 'data' => ['expense_category_id' => 1, 'title' => 'Unauthorized', 'amount' => 5000]],
            ['type' => 'settings_update', 'data' => ['client_updated_at' => now()->toIso8601String(), 'gym_name' => 'Hijacked Gym']],
            ['type' => 'unknown_action_xyz', 'data' => ['foo' => 'bar']],
        ];

        foreach ($disallowedActions as $action) {
            $this->actingAs($receptionist)
                ->postJson(route('api.offline.sync'), ['actions' => [$action]])
                ->assertForbidden();
        }

        // Mixed batch containing a valid fee_payment_create + disallowed action must reject the entire batch with 403
        $this->actingAs($receptionist)
            ->postJson(route('api.offline.sync'), [
                'actions' => [
                    $this->makeFeePaymentAction($member, $membership, 500, (string) Str::uuid()),
                    ['type' => 'member_delete', 'data' => ['id' => $member->id]],
                ],
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('fee_payments', 0);
        $this->assertNotSoftDeleted('members', ['id' => $member->id]);
    }

    public function test_receptionist_offline_fee_sync_rejects_overpayment_after_online_payment(): void
    {
        $receptionist = $this->createReceptionist(['fees.view', 'fees.collect']);
        [$member, $membership] = $this->createTestMembership(3000);
        $mutationId = (string) Str::uuid();

        // Simulate online payment clearing the full remaining balance first
        $onlineResponse = $this->actingAs($receptionist)->post(route('fees.pay'), [
            'member_membership_id' => $membership->id,
            'amount_paid'          => 3000,
            'payment_date'         => now()->toDateString(),
            'payment_method'       => 'cash',
        ]);
        $onlineResponse->assertRedirect();

        // Queued offline sync for the same membership must be rejected without creating a duplicate payment
        $offlineResponse = $this->actingAs($receptionist)->postJson(route('api.offline.sync'), [
            'actions' => [
                $this->makeFeePaymentAction($member, $membership, 3000, $mutationId),
            ],
        ]);

        $offlineResponse->assertStatus(422);
        $offlineResponse->assertJsonPath('synced', 0);
        $offlineResponse->assertJsonPath('failed', 1);
        $this->assertEquals(1, FeePayment::where('member_membership_id', $membership->id)->count());
        $this->assertEquals(3000, (float) $membership->fresh()->paid_amount);
        $this->assertEquals(0, (float) $membership->fresh()->remaining_amount);
        $this->assertDatabaseMissing('synced_mutations', ['mutation_id' => $mutationId]);
    }
}
