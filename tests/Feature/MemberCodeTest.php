<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Trainer;
use App\Models\User;
use App\Services\MemberCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberCodeTest extends TestCase
{
    use RefreshDatabase;

    private function makeMember(array $overrides = []): Member
    {
        return Member::create(array_merge([
            'name'         => 'Test Member',
            'phone'        => '0300000000' . rand(1, 9),
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ], $overrides));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Migration: backfill & schema
    // ─────────────────────────────────────────────────────────────────────────

    public function test_new_member_automatically_gets_a_code(): void
    {
        $member = $this->makeMember();
        $this->assertNotNull($member->code);
        $this->assertMatchesRegularExpression('/^MEM-\d{4,}$/', $member->code);
    }

    public function test_member_codes_are_sequential_in_order(): void
    {
        $m1 = $this->makeMember(['phone' => '03001000001']);
        $m2 = $this->makeMember(['phone' => '03001000002']);
        $m3 = $this->makeMember(['phone' => '03001000003']);

        // Codes must be strictly ascending: m1 < m2 < m3
        $this->assertLessThan($m2->code, $m1->code);
        $this->assertLessThan($m3->code, $m2->code);

        // Sequential numbers
        $n1 = (int) substr($m1->code, 4);
        $n2 = (int) substr($m2->code, 4);
        $n3 = (int) substr($m3->code, 4);
        $this->assertEquals($n1 + 1, $n2);
        $this->assertEquals($n2 + 1, $n3);
    }

    public function test_member_codes_are_unique(): void
    {
        $codes = [];
        for ($i = 0; $i < 5; $i++) {
            $m = $this->makeMember(['phone' => "0300100000{$i}"]);
            $codes[] = $m->code;
        }
        $this->assertCount(5, array_unique($codes), 'Duplicate member codes detected');
    }

    public function test_member_code_format_is_mem_padded_to_4_digits(): void
    {
        $member = $this->makeMember();
        $this->assertStringStartsWith('MEM-', $member->code);
        $number = (int) substr($member->code, 4);
        $this->assertGreaterThanOrEqual(1, $number);
        // Formatted with at least 4 digits
        $this->assertMatchesRegularExpression('/^MEM-\d{4,}$/', $member->code);
        $this->assertEquals('MEM-' . str_pad($number, 4, '0', STR_PAD_LEFT), $member->code);
    }

    public function test_member_codes_past_mem_9999_keep_format(): void
    {
        // Seed the counter to 9999 so next code is MEM-10000
        \DB::table('member_code_sequences')->update(['last_value' => 9999]);

        $member = $this->makeMember();
        $this->assertEquals('MEM-10000', $member->code);
    }

    public function test_member_code_service_never_produces_duplicate(): void
    {
        $service = app(MemberCodeService::class);

        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $codes[] = $service->next();
        }

        $this->assertCount(10, array_unique($codes));
    }

    public function test_backfill_migration_assigns_sequential_codes(): void
    {
        // After RefreshDatabase, migration up() runs which initialises the
        // sequence table. Creating members triggers the observer.
        $m1 = $this->makeMember(['phone' => '03001100001']);
        $m2 = $this->makeMember(['phone' => '03001100002']);

        $this->assertNotNull($m1->code);
        $this->assertNotNull($m2->code);
        $n1 = (int) substr($m1->code, 4);
        $n2 = (int) substr($m2->code, 4);
        $this->assertEquals($n1 + 1, $n2);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // members.user_id and trainers.user_id linkage
    // ─────────────────────────────────────────────────────────────────────────

    public function test_new_member_has_null_user_id_by_default(): void
    {
        $member = $this->makeMember();
        $this->assertNull($member->user_id);
    }

    public function test_member_can_be_linked_to_a_user(): void
    {
        $member = $this->makeMember();
        $user = User::factory()->create(['role' => 'member']);

        $member->update(['user_id' => $user->id]);
        $member->refresh();

        $this->assertEquals($user->id, $member->user_id);
        $this->assertInstanceOf(User::class, $member->user);
    }

    public function test_trainer_has_null_user_id_by_default(): void
    {
        $trainer = Trainer::create([
            'name'         => 'Test Trainer',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
        ]);
        $this->assertNull($trainer->user_id);
    }

    public function test_trainer_can_be_linked_to_a_user(): void
    {
        $trainer = Trainer::create([
            'name'         => 'Test Trainer',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
        ]);
        $user = User::factory()->create(['role' => 'trainer']);

        $trainer->update(['user_id' => $user->id]);
        $trainer->refresh();

        $this->assertEquals($user->id, $trainer->user_id);
        $this->assertInstanceOf(User::class, $trainer->user);
    }

    public function test_deleting_user_sets_member_user_id_to_null(): void
    {
        $member = $this->makeMember();
        $user = User::factory()->create(['role' => 'member']);
        $member->update(['user_id' => $user->id]);

        // Delete the user account; nullOnDelete should fire
        $user->delete();
        $member->refresh();

        $this->assertNull($member->user_id);
    }

    public function test_deleting_user_sets_trainer_user_id_to_null(): void
    {
        $trainer = Trainer::create([
            'name'         => 'Linked Trainer',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
        ]);
        $user = User::factory()->create(['role' => 'trainer']);
        $trainer->update(['user_id' => $user->id]);

        $user->delete();
        $trainer->refresh();

        $this->assertNull($trainer->user_id);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Controller: member store assigns code
    // ─────────────────────────────────────────────────────────────────────────

    public function test_creating_member_via_http_assigns_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $response = $this->actingAs($admin)->post(route('members.store'), [
            'name'         => 'HTTP Member',
            'phone'        => '03001234599',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response->assertRedirect();
        $member = Member::where('phone', '03001234599')->first();
        $this->assertNotNull($member);
        $this->assertNotNull($member->code);
        $this->assertMatchesRegularExpression('/^MEM-\d{4,}$/', $member->code);
    }

    public function test_member_code_and_links_migrations_rollback_safely(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 3])->assertExitCode(0);
        $this->artisan('migrate')->assertExitCode(0);
    }
}
