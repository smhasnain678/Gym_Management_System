<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeePayment;
use App\Models\GymSetting;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Models\MembershipPlan;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineSyncTest extends TestCase
{
    use RefreshDatabase;

    // ─── Helpers ───────────────────────────────────────────────────────────────

    private function createOwner(): User
    {
        return User::factory()->create([
            'name'     => 'Test Owner',
            'email'    => 'owner@warmup.test',
            'password' => bcrypt('password123'),
        ]);
    }

    // ─── Auth Guard Tests ──────────────────────────────────────────────────────

    public function test_guests_cannot_access_offline_sync_endpoint(): void
    {
        $response = $this->postJson(route('api.offline.sync'), []);
        $response->assertUnauthorized();
    }

    public function test_sync_endpoint_requires_actions_array(): void
    {
        $user     = $this->createOwner();
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), []);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['actions']);
    }

    public function test_sync_endpoint_rejects_empty_actions(): void
    {
        $user     = $this->createOwner();
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['actions']);
    }

    public function test_sync_endpoint_rejects_actions_without_type(): void
    {
        $user     = $this->createOwner();
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                ['data' => ['name' => 'test']],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['actions.0.type']);
    }

    // ─── member_create ─────────────────────────────────────────────────────────

    public function test_sync_can_create_member(): void
    {
        $user     = $this->createOwner();
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'member_create',
                    'data' => [
                        'name'         => 'Offline Member',
                        'phone'        => '03009999999',
                        'gender'       => 'male',
                        'joining_date' => now()->toDateString(),
                        'status'       => 'active',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();

        $this->assertEquals(1, $body['synced']);
        $this->assertEquals(0, $body['failed']);
        $this->assertEquals('success', $body['results'][0]['status']);

        $this->assertDatabaseHas('members', ['name' => 'Offline Member', 'phone' => '03009999999']);
    }

    public function test_sync_member_create_fails_with_missing_required_fields(): void
    {
        $user     = $this->createOwner();
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'member_create',
                    'data' => ['email' => 'no-required-fields@test.com'],
                ],
            ],
        ]);

        // Should return 422 (all failed)
        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
    }

    // ─── member_update ─────────────────────────────────────────────────────────

    public function test_sync_can_update_member(): void
    {
        $user = $this->createOwner();
        $member = Member::create([
            'name'         => 'Old Name',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'member_update',
                    'data' => [
                        'id'               => $member->id,
                        'client_updated_at' => $member->updated_at->toIso8601String(),
                        'name'             => 'Updated Name',
                        'phone'            => '03009876543',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('members', ['id' => $member->id, 'name' => 'Updated Name']);
    }

    public function test_sync_member_update_fails_without_id(): void
    {
        $user     = $this->createOwner();
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'member_update',
                    'data' => ['name' => 'No ID Provided'],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
    }

    // ─── attendance_create ─────────────────────────────────────────────────────

    public function test_sync_can_create_attendance(): void
    {
        $user   = $this->createOwner();
        $member = Member::create([
            'name'         => 'Attend Member',
            'phone'        => '03001111111',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'attendance_create',
                    'data' => [
                        'member_id'     => $member->id,
                        'date'          => now()->toDateString(),
                        'status'        => 'present',
                        'check_in_time' => '09:00:00',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendances', [
            'member_id' => $member->id,
            'status'    => 'present',
        ]);
    }

    public function test_sync_attendance_is_idempotent_for_same_member_date(): void
    {
        $user   = $this->createOwner();
        $member = Member::create([
            'name'         => 'Idem Member',
            'phone'        => '03002222222',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $date = now()->toDateString();

        // Create once
        $response1 = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [[
                'type' => 'attendance_create',
                'data' => ['member_id' => $member->id, 'date' => $date, 'status' => 'present'],
            ]],
        ]);
        
        $response1->assertOk();

        // Create again (should not fail / not duplicate)
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [[
                'type' => 'attendance_create',
                'data' => ['member_id' => $member->id, 'date' => $date, 'status' => 'present'],
            ]],
        ]);

        if ($response->status() !== 200) {
            dump($response->json());
        }
        $response->assertOk();
        $this->assertEquals(1, Attendance::where('member_id', $member->id)->count());
    }

    // ─── expense_create ────────────────────────────────────────────────────────

    public function test_sync_can_create_expense(): void
    {
        $user     = $this->createOwner();
        $category = ExpenseCategory::create(['name' => 'Rent']);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'expense_create',
                    'data' => [
                        'expense_category_id' => $category->id,
                        'title'               => 'Monthly Rent',
                        'amount'              => 25000,
                        'expense_date'        => now()->toDateString(),
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('expenses', ['title' => 'Monthly Rent', 'amount' => 25000]);
    }

    public function test_sync_expense_create_records_mutation_and_activity_log(): void
    {
        $user       = $this->createOwner();
        $category   = ExpenseCategory::create(['name' => 'Utilities']);
        $mutationId = (string) Str::uuid();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'expense_create',
                    'data' => [
                        'mutation_id'         => "  {$mutationId}  ",
                        'expense_category_id' => (string) $category->id,
                        'title'               => '  Electricity Bill  ',
                        'amount'              => '1500.50',
                        'expense_date'        => now()->toDateString(),
                        'paid_to'             => '  Power Utility  ',
                        'notes'               => '  June billing  ',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('synced', 1);
        $response->assertJsonPath('failed', 0);
        $response->assertJsonPath('results.0.status', 'success');

        $expense = Expense::where('title', 'Electricity Bill')->firstOrFail();
        $this->assertSame($expense->id, $response->json('results.0.id'));
        $this->assertSame('Power Utility', $expense->paid_to);
        $this->assertSame('June billing', $expense->notes);

        $this->assertDatabaseHas('synced_mutations', [
            'mutation_id' => $mutationId,
            'user_id'     => $user->id,
            'action_type' => 'expense_create',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $user->id,
            'action'       => 'Expense Added',
            'description'  => 'Expense of 1,500.50 added for Utilities.',
            'subject_type' => Expense::class,
            'subject_id'   => $expense->id,
        ]);
    }

    public function test_sync_expense_create_without_mutation_id_remains_backward_compatible(): void
    {
        $user     = $this->createOwner();
        $category = ExpenseCategory::create(['name' => 'Maintenance']);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'expense_create',
                    'data' => [
                        'expense_category_id' => $category->id,
                        'title'               => 'Legacy Queued Expense',
                        'amount'              => 850.00,
                        'expense_date'        => now()->toDateString(),
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('synced', 1);

        $expense = Expense::where('title', 'Legacy Queued Expense')->firstOrFail();
        $this->assertDatabaseCount('synced_mutations', 0);
        $this->assertDatabaseHas('activity_logs', [
            'action'       => 'Expense Added',
            'subject_type' => Expense::class,
            'subject_id'   => $expense->id,
        ]);
    }

    public function test_sync_expense_create_replayed_mutation_id_creates_single_expense_and_log(): void
    {
        $user       = $this->createOwner();
        $category   = ExpenseCategory::create(['name' => 'Equipment']);
        $mutationId = (string) Str::uuid();

        $payload = [
            'actions' => [
                [
                    'type' => 'expense_create',
                    'data' => [
                        'mutation_id'         => $mutationId,
                        'expense_category_id' => $category->id,
                        'title'               => 'Dumbbells Purchase',
                        'amount'              => 12000,
                        'expense_date'        => now()->toDateString(),
                    ],
                ],
            ],
        ];

        $first = $this->actingAs($user)->postJson(route('api.offline.sync'), $payload);
        $first->assertOk();
        $first->assertJsonPath('synced', 1);
        $this->assertNotNull($first->json('results.0.id'));

        $second = $this->actingAs($user)->postJson(route('api.offline.sync'), $payload);
        $second->assertOk();
        $second->assertJsonPath('synced', 1);
        $second->assertJsonPath('results.0.status', 'success');
        $this->assertNull($second->json('results.0.id'));

        $this->assertDatabaseCount('expenses', 1);
        $this->assertSame(1, ActivityLog::where('action', 'Expense Added')->count());
        $this->assertDatabaseCount('synced_mutations', 1);
    }

    public function test_sync_expense_create_duplicate_mutation_ids_in_same_batch_creates_single_expense(): void
    {
        $user       = $this->createOwner();
        $category   = ExpenseCategory::create(['name' => 'Salaries']);
        $mutationId = (string) Str::uuid();

        $action = [
            'type' => 'expense_create',
            'data' => [
                'mutation_id'         => $mutationId,
                'expense_category_id' => $category->id,
                'title'               => 'Trainer Salary',
                'amount'              => 30000,
                'expense_date'        => now()->toDateString(),
            ],
        ];

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [$action, $action],
        ]);

        $response->assertOk();
        $response->assertJsonPath('synced', 2);
        $response->assertJsonPath('failed', 0);
        $response->assertJsonPath('results.0.status', 'success');
        $response->assertJsonPath('results.1.status', 'success');
        $this->assertNotNull($response->json('results.0.id'));
        $this->assertNull($response->json('results.1.id'));

        $this->assertDatabaseCount('expenses', 1);
        $this->assertSame(1, ActivityLog::where('action', 'Expense Added')->count());
        $this->assertDatabaseCount('synced_mutations', 1);
    }

    public function test_sync_expense_create_invalid_payload_does_not_consume_mutation_id(): void
    {
        $user       = $this->createOwner();
        $category   = ExpenseCategory::create(['name' => 'Rent']);
        $mutationId = (string) Str::uuid();

        $fail = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'expense_create',
                    'data' => [
                        'mutation_id'         => $mutationId,
                        'expense_category_id' => $category->id,
                        'title'               => 'Invalid Retry Expense',
                        'amount'              => -100,
                        'expense_date'        => now()->toDateString(),
                    ],
                ],
            ],
        ]);

        $fail->assertStatus(422);
        $fail->assertJsonPath('synced', 0);
        $fail->assertJsonPath('failed', 1);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseMissing('synced_mutations', ['mutation_id' => $mutationId]);
        $this->assertSame(0, ActivityLog::where('action', 'Expense Added')->count());

        $retry = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'expense_create',
                    'data' => [
                        'mutation_id'         => $mutationId,
                        'expense_category_id' => $category->id,
                        'title'               => 'Valid Retry Expense',
                        'amount'              => 500,
                        'expense_date'        => now()->toDateString(),
                    ],
                ],
            ],
        ]);

        $retry->assertOk();
        $retry->assertJsonPath('synced', 1);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseHas('synced_mutations', [
            'mutation_id' => $mutationId,
            'action_type' => 'expense_create',
        ]);
        $this->assertSame(1, ActivityLog::where('action', 'Expense Added')->count());
    }

    public function test_sync_expense_create_validates_amount_date_category_lengths_and_mutation_id(): void
    {
        $user     = $this->createOwner();
        $category = ExpenseCategory::create(['name' => 'Miscellaneous']);
        $today    = now()->toDateString();

        $base = [
            'expense_category_id' => $category->id,
            'title'               => 'Valid Title',
            'amount'              => 100.00,
            'expense_date'        => $today,
        ];

        $invalidCases = [
            'zero amount'         => array_merge($base, ['amount' => 0]),
            'negative amount'     => array_merge($base, ['amount' => -50]),
            'non-numeric amount'  => array_merge($base, ['amount' => 'abc']),
            'overflow amount'     => array_merge($base, ['amount' => 100000000.00]),
            'missing date'        => array_diff_key($base, ['expense_date' => true]),
            'invalid date'        => array_merge($base, ['expense_date' => 'not-a-date']),
            'missing category'    => array_merge($base, ['expense_category_id' => 99999]),
            'non-int category'    => array_merge($base, ['expense_category_id' => 'abc']),
            'empty title'         => array_merge($base, ['title' => '']),
            'whitespace title'    => array_merge($base, ['title' => '   ']),
            'title over 150'      => array_merge($base, ['title' => str_repeat('T', 151)]),
            'paid_to over 150'    => array_merge($base, ['paid_to' => str_repeat('P', 151)]),
            'notes over 1000'     => array_merge($base, ['notes' => str_repeat('N', 1001)]),
            'malformed uuid'      => array_merge($base, ['mutation_id' => 'not-a-uuid']),
            'oversized uuid'      => array_merge($base, ['mutation_id' => str_repeat('a', 40)]),
            'non-string uuid'     => array_merge($base, ['mutation_id' => ['bad']]),
        ];

        foreach ($invalidCases as $label => $data) {
            $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
                'actions' => [['type' => 'expense_create', 'data' => $data]],
            ]);

            $response->assertStatus(422, "Expected 422 for case: {$label}");
            $response->assertJsonPath('synced', 0);
            $response->assertJsonPath('failed', 1);
            $response->assertJsonPath('results.0.status', 'error');
        }

        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('synced_mutations', 0);

        // Exact decimal(10,2) max is accepted
        $maxResponse = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'expense_create',
                    'data' => array_merge($base, [
                        'title'  => 'Max Amount Expense',
                        'amount' => 99999999.99,
                    ]),
                ],
            ],
        ]);

        $maxResponse->assertOk();
        $maxResponse->assertJsonPath('synced', 1);
        $this->assertDatabaseHas('expenses', [
            'title'  => 'Max Amount Expense',
            'amount' => 99999999.99,
        ]);
    }

    public function test_sync_expense_create_rolls_back_expense_and_mutation_if_activity_log_fails(): void
    {
        $user       = $this->createOwner();
        $category   = ExpenseCategory::create(['name' => 'Utilities']);
        $mutationId = (string) Str::uuid();
        $eventName  = 'eloquent.creating: ' . ActivityLog::class;

        Event::listen($eventName, function () {
            throw new \RuntimeException('Simulated offline expense audit failure');
        });

        try {
            $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
                'actions' => [
                    [
                        'type' => 'expense_create',
                        'data' => [
                            'mutation_id'         => $mutationId,
                            'expense_category_id' => $category->id,
                            'title'               => 'Rollback Test Expense',
                            'amount'              => 400,
                            'expense_date'        => now()->toDateString(),
                        ],
                    ],
                ],
            ]);
        } finally {
            Event::forget($eventName);
        }

        $response->assertStatus(422);
        $response->assertJsonPath('synced', 0);
        $response->assertJsonPath('failed', 1);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseMissing('synced_mutations', ['mutation_id' => $mutationId]);
    }

    public function test_sync_expense_create_mixed_valid_and_invalid_batch(): void
    {
        $user       = $this->createOwner();
        $category   = ExpenseCategory::create(['name' => 'Equipment']);
        $validId    = (string) Str::uuid();
        $invalidId  = (string) Str::uuid();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'expense_create',
                    'data' => [
                        'mutation_id'         => $validId,
                        'expense_category_id' => $category->id,
                        'title'               => 'Valid Batch Expense',
                        'amount'              => 750,
                        'expense_date'        => now()->toDateString(),
                    ],
                ],
                [
                    'type' => 'expense_create',
                    'data' => [
                        'mutation_id'         => $invalidId,
                        'expense_category_id' => $category->id,
                        'title'               => 'Bad Batch Expense',
                        'amount'              => -10,
                        'expense_date'        => now()->toDateString(),
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('synced', 1);
        $response->assertJsonPath('failed', 1);
        $response->assertJsonPath('results.0.status', 'success');
        $response->assertJsonPath('results.1.status', 'error');

        $this->assertDatabaseHas('expenses', ['title' => 'Valid Batch Expense']);
        $this->assertDatabaseMissing('expenses', ['title' => 'Bad Batch Expense']);
        $this->assertDatabaseHas('synced_mutations', ['mutation_id' => $validId]);
        $this->assertDatabaseMissing('synced_mutations', ['mutation_id' => $invalidId]);
    }

    public function test_sync_expense_create_deduplicates_even_after_category_is_deleted(): void
    {
        $user       = $this->createOwner();
        $category   = ExpenseCategory::create(['name' => 'Temporary']);
        $mutationId = (string) Str::uuid();

        $payload = [
            'actions' => [
                [
                    'type' => 'expense_create',
                    'data' => [
                        'mutation_id'         => $mutationId,
                        'expense_category_id' => $category->id,
                        'title'               => 'One-Off Expense',
                        'amount'              => 300,
                        'expense_date'        => now()->toDateString(),
                    ],
                ],
            ],
        ];

        $this->actingAs($user)->postJson(route('api.offline.sync'), $payload)
            ->assertOk()
            ->assertJsonPath('synced', 1);

        // Remove the expense and its category after initial sync
        Expense::query()->delete();
        $category->delete();

        // Replaying the same mutation_id still deduplicates cleanly before category validation
        $replay = $this->actingAs($user)->postJson(route('api.offline.sync'), $payload);
        $replay->assertOk();
        $replay->assertJsonPath('synced', 1);
        $replay->assertJsonPath('failed', 0);
        $replay->assertJsonPath('results.0.status', 'success');
        $this->assertNull($replay->json('results.0.id'));
        $this->assertDatabaseCount('expenses', 0);
    }

    // ─── fee_payment_create ────────────────────────────────────────────────────

    public function test_sync_can_create_fee_payment(): void
    {
        $user   = $this->createOwner();
        $plan   = MembershipPlan::create(['name' => 'Monthly', 'duration_days' => 30, 'price' => 3000]);
        $member = Member::create([
            'name'         => 'Fee Member',
            'phone'        => '03003333333',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 3000,
            'paid_amount'        => 0,
            'remaining_amount'   => 3000,
            'status'             => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'           => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 3000,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('fee_payments', [
            'member_id'   => $member->id,
            'amount_paid' => 3000,
        ]);
    }

    public function test_sync_fee_payment_updates_membership_paid_and_remaining_amounts(): void
    {
        $user   = $this->createOwner();
        $plan   = MembershipPlan::create(['name' => 'Monthly', 'duration_days' => 30, 'price' => 3000]);
        $member = Member::create([
            'name'         => 'Fee Member',
            'phone'        => '03003333333',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 3000,
            'paid_amount'        => 0,
            'remaining_amount'   => 3000,
            'status'             => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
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
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals(0, $body['failed']);

        $membership->refresh();
        $this->assertEquals(1000, (float) $membership->paid_amount);
        $this->assertEquals(2000, (float) $membership->remaining_amount);
    }

    public function test_sync_fee_payment_rejects_overpayment_with_structured_error(): void
    {
        $user   = $this->createOwner();
        $plan   = MembershipPlan::create(['name' => 'Monthly', 'duration_days' => 30, 'price' => 3000]);
        $member = Member::create([
            'name'         => 'Fee Member',
            'phone'        => '03003333333',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 3000,
            'paid_amount'        => 2000,
            'remaining_amount'   => 1000,
            'status'             => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1500, // Exceeds remaining 1000
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsString('exceeds the remaining balance', $body['results'][0]['message']);

        $this->assertDatabaseMissing('fee_payments', [
            'member_membership_id' => $membership->id,
            'amount_paid'          => 1500,
        ]);
        $this->assertEquals(1000, (float) $membership->fresh()->remaining_amount);
    }

    public function test_sync_fee_payment_fails_when_membership_not_found(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => 1,
                        'member_membership_id' => 999999,
                        'amount_paid'          => 500,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsString('membership', strtolower($body['results'][0]['message']));
    }

    public function test_sync_fee_payment_accepts_repeated_identical_payloads_without_dedup_in_v1(): void
    {
        $user   = $this->createOwner();
        $plan   = MembershipPlan::create(['name' => 'Monthly', 'duration_days' => 30, 'price' => 3000]);
        $member = Member::create([
            'name'         => 'Fee Member',
            'phone'        => '03003333333',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 3000,
            'paid_amount'        => 0,
            'remaining_amount'   => 3000,
            'status'             => 'active',
        ]);

        $paymentAction = [
            'type' => 'fee_payment_create',
            'data' => [
                'member_id'            => $member->id,
                'member_membership_id' => $membership->id,
                'amount_paid'          => 1000,
                'payment_date'         => now()->toDateString(),
                'payment_method'       => 'cash',
            ],
        ];

        // Sending two identical payment actions in the same batch
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                $paymentAction,
                $paymentAction,
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(2, $body['synced']);
        $this->assertEquals(0, $body['failed']);

        // In V1, both identical payments are processed (dedup is planned for v2.0 via mutation_id)
        $this->assertCount(2, FeePayment::where('member_membership_id', $membership->id)->get());
        $membership->refresh();
        $this->assertEquals(2000, (float) $membership->paid_amount);
        $this->assertEquals(1000, (float) $membership->remaining_amount);
    }

    public function test_sync_fee_payment_rejects_negative_or_zero_amount(): void
    {
        $user   = $this->createOwner();
        $plan   = MembershipPlan::create(['name' => 'Monthly', 'duration_days' => 30, 'price' => 3000]);
        $member = Member::create([
            'name'         => 'Fee Member',
            'phone'        => '03003333333',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 3000,
            'paid_amount'        => 0,
            'remaining_amount'   => 3000,
            'status'             => 'active',
        ]);

        // Zero payment
        $responseZero = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 0,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);
        $responseZero->assertStatus(422);

        // Negative payment
        $responseNeg = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => -100,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);
        $responseNeg->assertStatus(422);

        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
    }

    public function test_sync_fee_payment_rejects_soft_deleted_member_membership(): void
    {
        $user   = $this->createOwner();
        $plan   = MembershipPlan::create(['name' => 'Monthly', 'duration_days' => 30, 'price' => 3000]);
        $member = Member::create([
            'name'         => 'Soft Deleted Member',
            'phone'        => '03003333333',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 3000,
            'paid_amount'        => 0,
            'remaining_amount'   => 3000,
            'status'             => 'active',
        ]);

        // Soft delete the member
        $member->delete();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsString('member', strtolower($body['results'][0]['message']));

        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
    }

    public function test_sync_fee_payment_ignores_client_supplied_receipt_number(): void
    {
        $user   = $this->createOwner();
        $plan   = MembershipPlan::create(['name' => 'Monthly', 'duration_days' => 30, 'price' => 3000]);
        $member = Member::create([
            'name'         => 'Fee Member',
            'phone'        => '03003333333',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 3000,
            'paid_amount'        => 0,
            'remaining_amount'   => 3000,
            'status'             => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                        'receipt_number'       => 'CLIENT-FORGED-REC-999',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $payment = FeePayment::where('member_membership_id', $membership->id)->first();
        $this->assertNotNull($payment);
        $this->assertNull($payment->receipt_number);
    }

    public function test_sync_fee_payment_creates_activity_log(): void
    {
        $user   = $this->createOwner();
        $plan   = MembershipPlan::create(['name' => 'Monthly', 'duration_days' => 30, 'price' => 3000]);
        $member = Member::create([
            'name'         => 'Log Member',
            'phone'        => '03003333333',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 3000,
            'paid_amount'        => 0,
            'remaining_amount'   => 3000,
            'status'             => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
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
        $payment = FeePayment::where('member_membership_id', $membership->id)->first();

        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $user->id,
            'action'       => 'Fee Received',
            'subject_type' => FeePayment::class,
            'subject_id'   => $payment->id,
        ]);
    }

    public function test_sync_batch_continues_when_fee_payment_fails_and_rolls_back_failed_action(): void
    {
        $user   = $this->createOwner();
        $plan   = MembershipPlan::create(['name' => 'Monthly', 'duration_days' => 30, 'price' => 3000]);
        $member = Member::create([
            'name'         => 'Batch Member',
            'phone'        => '03003333333',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 3000,
            'paid_amount'        => 0,
            'remaining_amount'   => 3000,
            'status'             => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                // Action 0: Overpayment (fails)
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 5000, // exceeds 3000
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
                // Action 1: Valid member create (succeeds)
                [
                    'type' => 'member_create',
                    'data' => [
                        'name'         => 'Second Batch Member',
                        'phone'        => '03007777777',
                        'gender'       => 'female',
                        'joining_date' => now()->toDateString(),
                        'status'       => 'active',
                    ],
                ],
            ],
        ]);

        // Mixed batch: 1 synced, 1 failed → returns 200
        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals(1, $body['failed']);

        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertEquals('success', $body['results'][1]['status']);

        // Failed action rolled back
        $this->assertDatabaseMissing('fee_payments', [
            'member_membership_id' => $membership->id,
            'amount_paid'          => 5000,
        ]);
        $this->assertEquals(0, (float) $membership->fresh()->paid_amount);
        $this->assertEquals(3000, (float) $membership->fresh()->remaining_amount);

        // Successful action persisted
        $this->assertDatabaseHas('members', ['name' => 'Second Batch Member']);
    }

    // ─── Date validation ──────────────────────────────────────────────────────

    /** Helper: create a standard membership for date-validation tests. */
    private function makeMembershipForDateTests(int $totalAmount = 5000): array
    {
        $plan = MembershipPlan::create(['name' => 'Date-Test Plan', 'duration_days' => 30, 'price' => $totalAmount]);
        $member = Member::create([
            'name'         => 'Date Test Member',
            'phone'        => '03001112222',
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

    public function test_sync_fee_payment_rejects_invalid_payment_date_string(): void
    {
        $user = $this->createOwner();
        [$member, $membership] = $this->makeMembershipForDateTests();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => 'not-a-date',
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        // Single failing action → 422 (all-failed rule)
        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsStringIgnoringCase('payment_date', $body['results'][0]['message']);

        // No fee_payment row created
        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
    }

    public function test_sync_fee_payment_rejects_relative_word_as_payment_date(): void
    {
        $user = $this->createOwner();
        [$member, $membership] = $this->makeMembershipForDateTests();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => 'tomorrow',
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsStringIgnoringCase('payment_date', $body['results'][0]['message']);

        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
    }

    public function test_sync_fee_payment_rejects_invalid_due_date_string(): void
    {
        $user = $this->createOwner();
        [$member, $membership] = $this->makeMembershipForDateTests();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => now()->toDateString(),
                        'due_date'             => 'not-a-date',
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsStringIgnoringCase('due_date', $body['results'][0]['message']);

        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
    }

    public function test_sync_fee_payment_rejects_invalid_payment_date_and_batch_continues(): void
    {
        $user = $this->createOwner();
        [$member, $membership] = $this->makeMembershipForDateTests();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                // Action 0: bad date (fails)
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => 'not-a-date',
                        'payment_method'       => 'cash',
                    ],
                ],
                // Action 1: valid member create (must succeed)
                [
                    'type' => 'member_create',
                    'data' => [
                        'name'         => 'Date Batch Survivor',
                        'phone'        => '03009998877',
                        'gender'       => 'male',
                        'joining_date' => now()->toDateString(),
                        'status'       => 'active',
                    ],
                ],
            ],
        ]);

        // Mixed → 200
        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error',   $body['results'][0]['status']);
        $this->assertEquals('success', $body['results'][1]['status']);

        // Failed action rolled back
        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
        $this->assertEquals(0,     (float) $membership->fresh()->paid_amount);
        $this->assertEquals(5000,  (float) $membership->fresh()->remaining_amount);

        // Successor persisted
        $this->assertDatabaseHas('members', ['name' => 'Date Batch Survivor']);
    }

    public function test_sync_fee_payment_accepts_exact_remaining_amount_with_decimals(): void
    {
        $user = $this->createOwner();
        $plan = MembershipPlan::create(['name' => 'Decimal Plan', 'duration_days' => 30, 'price' => 100.30]);
        $member = Member::create([
            'name'         => 'Decimal Member',
            'phone'        => '03001234321',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);
        $membership = MemberMembership::create([
            'member_id'          => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date'         => now()->toDateString(),
            'end_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 100.30,
            'paid_amount'        => 0,
            'remaining_amount'   => 100.30,
            'status'             => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 100.30,     // exactly equals remaining
                        'payment_date'         => now()->toDateString(),
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals(0, $body['failed']);

        $fresh = $membership->fresh();
        $this->assertEquals(100.30, round((float) $fresh->paid_amount, 2));
        $this->assertEquals(0.00,   round((float) $fresh->remaining_amount, 2));

        // Payment row created correctly
        $this->assertDatabaseHas('fee_payments', [
            'member_membership_id' => $membership->id,
            'amount_paid'          => 100.30,
        ]);
    }

    // ─── Non-string date type safety (TypeError guard) ────────────────────────

    public function test_sync_fee_payment_rejects_array_as_payment_date(): void
    {
        $user = $this->createOwner();
        [$member, $membership] = $this->makeMembershipForDateTests();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => ['2026-11-04'], // array instead of string
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsStringIgnoringCase('payment_date', $body['results'][0]['message']);
        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
    }

    public function test_sync_fee_payment_rejects_boolean_as_payment_date(): void
    {
        $user = $this->createOwner();
        [$member, $membership] = $this->makeMembershipForDateTests();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => true, // boolean instead of string
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsStringIgnoringCase('payment_date', $body['results'][0]['message']);
        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
    }

    public function test_sync_fee_payment_rejects_array_as_due_date(): void
    {
        $user = $this->createOwner();
        [$member, $membership] = $this->makeMembershipForDateTests();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => now()->toDateString(),
                        'due_date'             => ['2026-12-04'], // array instead of string
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsStringIgnoringCase('due_date', $body['results'][0]['message']);
        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
    }

    // ─── Impossible calendar dates (overflow) ─────────────────────────────────

    public function test_sync_fee_payment_rejects_overflowed_payment_date_feb31(): void
    {
        $user = $this->createOwner();
        [$member, $membership] = $this->makeMembershipForDateTests();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => '2026-02-31', // February has at most 28/29 days
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        // Single failing action → 422 (all-failed rule)
        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsStringIgnoringCase('payment_date', $body['results'][0]['message']);
        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
    }

    public function test_sync_fee_payment_rejects_invalid_month_in_payment_date(): void
    {
        $user = $this->createOwner();
        [$member, $membership] = $this->makeMembershipForDateTests();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => '2026-13-01', // month 13 does not exist
                        'payment_method'       => 'cash',
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
        $this->assertStringContainsStringIgnoringCase('payment_date', $body['results'][0]['message']);
        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
    }

    public function test_sync_fee_payment_rejects_overflowed_due_date_feb30(): void
    {
        $user = $this->createOwner();
        [$member, $membership] = $this->makeMembershipForDateTests();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'fee_payment_create',
                    'data' => [
                        'member_id'            => $member->id,
                        'member_membership_id' => $membership->id,
                        'amount_paid'          => 1000,
                        'payment_date'         => now()->toDateString(),
                        'due_date'             => '2026-02-30', // February never has 30 days
                        'payment_method'       => 'cash',
                    ],
                ],
                // Second action: valid member_create — batch must continue
                [
                    'type' => 'member_create',
                    'data' => [
                        'name'         => 'Overflow Batch Survivor',
                        'phone'        => '03006665544',
                        'gender'       => 'male',
                        'joining_date' => now()->toDateString(),
                        'status'       => 'active',
                    ],
                ],
            ],
        ]);

        // Mixed batch → 200
        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error',   $body['results'][0]['status']);
        $this->assertStringContainsStringIgnoringCase('due_date', $body['results'][0]['message']);
        $this->assertEquals('success', $body['results'][1]['status']);

        // Failed action rolled back
        $this->assertDatabaseMissing('fee_payments', ['member_membership_id' => $membership->id]);
        // Successful action persisted
        $this->assertDatabaseHas('members', ['name' => 'Overflow Batch Survivor']);
    }

    // ─── Unknown action type ───────────────────────────────────────────────────

    public function test_sync_handles_unknown_action_type_gracefully(): void
    {
        $user     = $this->createOwner();
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'unknown_action_xyz',
                    'data' => ['dummy' => 'data'],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
    }

    // ─── Mixed batch ───────────────────────────────────────────────────────────

    public function test_sync_handles_mixed_success_and_failure_batch(): void
    {
        $user     = $this->createOwner();
        $category = ExpenseCategory::create(['name' => 'Utilities']);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                // Valid action
                [
                    'type' => 'member_create',
                    'data' => [
                        'name'         => 'Valid Member',
                        'phone'        => '03004444444',
                        'gender'       => 'male',
                        'joining_date' => now()->toDateString(),
                        'status'       => 'active',
                    ],
                ],
                // Invalid action (missing required fields)
                [
                    'type' => 'member_create',
                    'data' => ['email' => 'nomandatory@test.com'],
                ],
            ],
        ]);

        // Partial success: 1 synced, 1 failed → returns 200
        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals(1, $body['failed']);

        $this->assertDatabaseHas('members', ['name' => 'Valid Member']);
    }

    // ─── Activity Log ─────────────────────────────────────────────────────────

    public function test_successful_sync_logs_activity(): void
    {
        $user     = $this->createOwner();
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'member_create',
                    'data' => [
                        'name'         => 'Log Test Member',
                        'phone'        => '03005555555',
                        'gender'       => 'female',
                        'joining_date' => now()->toDateString(),
                        'status'       => 'active',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action'  => 'Offline Sync',
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Phase 15 Tests
    // ═══════════════════════════════════════════════════════════════════════════

    // ─── member_delete ────────────────────────────────────────────────────────

    public function test_guest_cannot_sync_member_delete(): void
    {
        $response = $this->postJson(route('api.offline.sync'), [
            'actions' => [['type' => 'member_delete', 'data' => ['id' => 1]]],
        ]);
        $response->assertUnauthorized();
    }

    public function test_sync_can_delete_member(): void
    {
        $user   = $this->createOwner();
        $member = Member::create([
            'name'         => 'Delete Me',
            'phone'        => '03010000001',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                ['type' => 'member_delete', 'data' => ['id' => $member->id]],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals('success', $body['results'][0]['status']);

        // Member should be soft-deleted
        $this->assertSoftDeleted('members', ['id' => $member->id]);
    }

    public function test_sync_member_delete_is_idempotent_for_nonexistent_member(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                ['type' => 'member_delete', 'data' => ['id' => 99999]],
            ],
        ]);

        // Non-existent member treated as already deleted — success
        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals('success', $body['results'][0]['status']);
    }

    public function test_sync_member_delete_fails_without_id(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                // Provide non-empty data (passes outer validation) but without 'id'
                ['type' => 'member_delete', 'data' => ['note' => 'no id provided']],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
    }

    // ─── trainer_create ───────────────────────────────────────────────────────

    public function test_sync_can_create_trainer(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'trainer_create',
                    'data' => [
                        'name'         => 'New Offline Trainer',
                        'phone'        => '03020000001',
                        'gender'       => 'male',
                        'joining_date' => now()->toDateString(),
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals('success', $body['results'][0]['status']);
        $this->assertDatabaseHas('trainers', ['name' => 'New Offline Trainer']);
    }

    public function test_sync_trainer_create_fails_with_missing_required_fields(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'trainer_create',
                    'data' => ['email' => 'no-required@test.com'],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['failed']);
    }

    public function test_sync_trainer_create_rejects_invalid_gender(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'trainer_create',
                    'data' => [
                        'name'         => 'Bad Gender Trainer',
                        'phone'        => '03020000002',
                        'gender'       => 'robot',
                        'joining_date' => now()->toDateString(),
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
    }

    public function test_sync_trainer_create_rejects_negative_salary(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'trainer_create',
                    'data' => [
                        'name'         => 'Neg Salary Trainer',
                        'phone'        => '03020000003',
                        'gender'       => 'female',
                        'joining_date' => now()->toDateString(),
                        'salary'       => -500,
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(1, $body['failed']);
    }

    public function test_guest_cannot_sync_trainer_create(): void
    {
        $response = $this->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'trainer_create',
                    'data' => ['name' => 'Ghost Trainer', 'phone' => '0300', 'gender' => 'male', 'joining_date' => now()->toDateString()],
                ],
            ],
        ]);
        $response->assertUnauthorized();
    }

    // ─── trainer_update ───────────────────────────────────────────────────────

    public function test_sync_can_update_trainer_with_fresh_timestamp(): void
    {
        $user    = $this->createOwner();
        $trainer = Trainer::create([
            'name'         => 'Trainer Original',
            'phone'        => '03030000001',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'is_active'    => true,
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'trainer_update',
                    'data' => [
                        'id'               => $trainer->id,
                        'client_updated_at' => $trainer->updated_at->toIso8601String(),
                        'name'             => 'Trainer Updated',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals('success', $body['results'][0]['status']);
        $this->assertDatabaseHas('trainers', ['id' => $trainer->id, 'name' => 'Trainer Updated']);
    }

    public function test_sync_trainer_update_rejected_when_server_is_newer(): void
    {
        $user    = $this->createOwner();
        $trainer = Trainer::create([
            'name'         => 'Server Fresh Trainer',
            'phone'        => '03030000002',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'is_active'    => true,
        ]);

        // Simulate server being updated AFTER the client captured their timestamp
        $staleClientTimestamp = now()->subHour()->toIso8601String();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'trainer_update',
                    'data' => [
                        'id'               => $trainer->id,
                        'client_updated_at' => $staleClientTimestamp,
                        'name'             => 'Should Not Be Saved',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['conflicts']);
        $this->assertEquals('conflict', $body['results'][0]['status']);

        // DB should remain unchanged
        $this->assertDatabaseHas('trainers', ['id' => $trainer->id, 'name' => 'Server Fresh Trainer']);
    }

    public function test_sync_trainer_update_fails_without_id(): void
    {
        $user = $this->createOwner();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                ['type' => 'trainer_update', 'data' => ['name' => 'No ID']],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(1, $body['failed']);
    }

    public function test_sync_trainer_update_fails_without_client_timestamp(): void
    {
        $user    = $this->createOwner();
        $trainer = Trainer::create([
            'name'         => 'No TS Trainer',
            'phone'        => '03030000003',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'is_active'    => true,
        ]);

        // No client_updated_at provided → should return conflict (cannot verify freshness)
        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'trainer_update',
                    'data' => ['id' => $trainer->id, 'name' => 'No Timestamp'],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['conflicts']);
        $this->assertEquals('conflict', $body['results'][0]['status']);
    }

    // ─── settings_update ──────────────────────────────────────────────────────

    public function test_sync_can_update_settings_with_fresh_timestamp(): void
    {
        $user     = $this->createOwner();
        $settings = GymSetting::create([
            'gym_name'        => 'Original Gym',
            'owner_name'      => 'Owner',
            'currency'        => 'PKR',
            'currency_symbol' => 'Rs',
            'timezone'        => 'Asia/Karachi',
            'language'        => 'en',
            'theme'           => 'light',
            'date_format'     => 'd/m/Y',
            'time_format'     => '12h',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'settings_update',
                    'data' => [
                        'client_updated_at' => $settings->updated_at->toIso8601String(),
                        'gym_name'          => 'Updated Gym Name',
                        'language'          => 'ur',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals('success', $body['results'][0]['status']);
        $this->assertDatabaseHas('gym_settings', ['gym_name' => 'Updated Gym Name', 'language' => 'ur']);
    }

    public function test_sync_settings_update_rejected_when_server_is_newer(): void
    {
        $user     = $this->createOwner();
        $settings = GymSetting::create([
            'gym_name'        => 'Fresh Gym',
            'owner_name'      => 'Owner',
            'currency'        => 'PKR',
            'currency_symbol' => 'Rs',
            'timezone'        => 'Asia/Karachi',
            'language'        => 'en',
            'theme'           => 'light',
            'date_format'     => 'd/m/Y',
            'time_format'     => '12h',
        ]);

        $staleClientTimestamp = now()->subHour()->toIso8601String();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'settings_update',
                    'data' => [
                        'client_updated_at' => $staleClientTimestamp,
                        'gym_name'          => 'Should Not Save',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['conflicts']);
        $this->assertEquals('conflict', $body['results'][0]['status']);
        $this->assertDatabaseHas('gym_settings', ['gym_name' => 'Fresh Gym']);
    }

    public function test_sync_settings_update_rejects_invalid_language(): void
    {
        $user     = $this->createOwner();
        $settings = GymSetting::create([
            'gym_name'        => 'Test Gym',
            'owner_name'      => 'Owner',
            'currency'        => 'PKR',
            'currency_symbol' => 'Rs',
            'timezone'        => 'Asia/Karachi',
            'language'        => 'en',
            'theme'           => 'light',
            'date_format'     => 'd/m/Y',
            'time_format'     => '12h',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'settings_update',
                    'data' => [
                        'client_updated_at' => $settings->updated_at->toIso8601String(),
                        'language'          => 'fr', // not supported
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(1, $body['failed']);
        $this->assertEquals('error', $body['results'][0]['status']);
    }

    public function test_sync_settings_update_rejects_invalid_theme(): void
    {
        $user     = $this->createOwner();
        $settings = GymSetting::create([
            'gym_name'        => 'Theme Test Gym',
            'owner_name'      => 'Owner',
            'currency'        => 'PKR',
            'currency_symbol' => 'Rs',
            'timezone'        => 'Asia/Karachi',
            'language'        => 'en',
            'theme'           => 'light',
            'date_format'     => 'd/m/Y',
            'time_format'     => '12h',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'settings_update',
                    'data' => [
                        'client_updated_at' => $settings->updated_at->toIso8601String(),
                        'theme'             => 'rainbow', // invalid
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422);
        $body = $response->json();
        $this->assertEquals(1, $body['failed']);
    }

    // ─── LWW: member_update conflict resolution ───────────────────────────────

    public function test_sync_member_update_rejected_when_server_is_newer(): void
    {
        $user   = $this->createOwner();
        $member = Member::create([
            'name'         => 'LWW Member',
            'phone'        => '03040000001',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        // Client uses a timestamp older than the server record's updated_at
        $staleTimestamp = now()->subHour()->toIso8601String();

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'member_update',
                    'data' => [
                        'id'               => $member->id,
                        'client_updated_at' => $staleTimestamp,
                        'name'             => 'Should Not Be Saved',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(0, $body['synced']);
        $this->assertEquals(1, $body['conflicts']);
        $this->assertEquals('conflict', $body['results'][0]['status']);
        $this->assertDatabaseHas('members', ['id' => $member->id, 'name' => 'LWW Member']);
    }

    public function test_sync_member_update_succeeds_with_fresh_timestamp(): void
    {
        $user   = $this->createOwner();
        $member = Member::create([
            'name'         => 'Fresh TS Member',
            'phone'        => '03040000002',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'member_update',
                    'data' => [
                        'id'               => $member->id,
                        'client_updated_at' => $member->updated_at->toIso8601String(),
                        'name'             => 'LWW Updated Name',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals('success', $body['results'][0]['status']);
        $this->assertDatabaseHas('members', ['id' => $member->id, 'name' => 'LWW Updated Name']);
    }

    public function test_sync_member_update_without_timestamp_is_rejected_as_conflict(): void
    {
        $user   = $this->createOwner();
        $member = Member::create([
            'name'         => 'No TS Member',
            'phone'        => '03040000003',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'member_update',
                    'data' => [
                        'id'   => $member->id,
                        'name' => 'No Timestamp Update',
                        // no client_updated_at
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['conflicts']);
        $this->assertEquals('conflict', $body['results'][0]['status']);
        $this->assertDatabaseHas('members', ['id' => $member->id, 'name' => 'No TS Member']);
    }

    // ─── Conflict response structure ──────────────────────────────────────────

    public function test_conflict_response_has_correct_structure(): void
    {
        $user   = $this->createOwner();
        $member = Member::create([
            'name'         => 'Struct Member',
            'phone'        => '03050000001',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                [
                    'type' => 'member_update',
                    'data' => [
                        'id'               => $member->id,
                        'client_updated_at' => now()->subHour()->toIso8601String(),
                        'name'             => 'Conflict Test',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();

        $this->assertArrayHasKey('synced', $body);
        $this->assertArrayHasKey('failed', $body);
        $this->assertArrayHasKey('conflicts', $body);
        $this->assertArrayHasKey('results', $body);
        $this->assertEquals('conflict', $body['results'][0]['status']);
        $this->assertArrayHasKey('message', $body['results'][0]);
    }

    public function test_conflict_does_not_corrupt_unrelated_successful_actions(): void
    {
        $user   = $this->createOwner();
        $member = Member::create([
            'name'         => 'Conflict Isolation',
            'phone'        => '03050000002',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($user)->postJson(route('api.offline.sync'), [
            'actions' => [
                // Conflicted update
                [
                    'type' => 'member_update',
                    'data' => [
                        'id'               => $member->id,
                        'client_updated_at' => now()->subHour()->toIso8601String(),
                        'name'             => 'Should Not Save',
                    ],
                ],
                // Valid unrelated creation
                [
                    'type' => 'member_create',
                    'data' => [
                        'name'         => 'New From Batch',
                        'phone'        => '03050000003',
                        'gender'       => 'female',
                        'joining_date' => now()->toDateString(),
                        'status'       => 'active',
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $body = $response->json();
        $this->assertEquals(1, $body['synced']);
        $this->assertEquals(1, $body['conflicts']);
        $this->assertEquals(0, $body['failed']);

        // Conflicted member unchanged
        $this->assertDatabaseHas('members', ['id' => $member->id, 'name' => 'Conflict Isolation']);
        // New member created successfully
        $this->assertDatabaseHas('members', ['name' => 'New From Batch']);
    }
}
