<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\GymSetting;
use App\Models\Member;
use App\Models\MemberDietMeal;
use App\Models\MemberDietPlan;
use App\Models\MemberWorkoutExercise;
use App\Models\MemberWorkoutPlan;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberWorkoutAndDietPlansTest extends TestCase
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

    private function createTrainerUser(array $permissions = ['members.view', 'workouts.manage', 'diets.manage']): array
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
            'name'         => 'Athlete Member',
            'email'        => 'athlete' . uniqid() . '@example.com',
            'phone'        => '0300' . rand(1000000, 9999999),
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
    // 1. Trainer Scoping & Permissions (Workout Plans)
    // ─────────────────────────────────────────────────────────────────────────

    public function test_trainer_with_permission_can_view_assigned_member_workout_plans(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser(['members.view', 'workouts.manage']);

        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Member One',
            'phone'        => '03001112244',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $plan = MemberWorkoutPlan::create([
            'member_id'    => $assignedMember->id,
            'created_by'   => $trainerUser->id,
            'plan_name'    => 'Hypertrophy Phase 1',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->get(route('workout-plans.show', $plan));
        $response->assertStatus(200);
        $response->assertSee('Hypertrophy Phase 1');
    }

    public function test_trainer_cannot_view_unassigned_member_workout_plan_returns_403(): void
    {
        [$trainerUser] = $this->createTrainerUser(['members.view', 'workouts.manage']);

        $unassignedMember = Member::create([
            'trainer_id'   => null,
            'name'         => 'Unassigned Member',
            'phone'        => '03009998811',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $plan = MemberWorkoutPlan::create([
            'member_id'    => $unassignedMember->id,
            'created_by'   => null,
            'plan_name'    => 'Unassigned Plan',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->get(route('workout-plans.show', $plan));
        $response->assertStatus(403);
    }

    public function test_trainer_with_permission_can_create_workout_plan_for_assigned_member(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser(['members.view', 'workouts.manage']);

        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Member Two',
            'phone'        => '03001112255',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->post(route('members.workout-plans.store', $assignedMember), [
            'plan_name'    => 'Strength Routine A',
            'fitness_goal' => 'Maintenance',
            'start_date'   => now()->toDateString(),
            'end_date'     => now()->addMonths(2)->toDateString(),
            'status'       => 'active',
            'notes'        => 'Focus on compound lifts',
            'exercises'    => [
                [
                    'exercise_name'        => 'Barbell Squat',
                    'target_muscle_group' => 'Legs',
                    'sets'                 => 4,
                    'reps'                 => '8-10',
                    'rest_interval'        => 90,
                    'order_index'          => 1,
                ],
                [
                    'exercise_name'        => 'Bench Press',
                    'target_muscle_group' => 'Chest',
                    'sets'                 => 3,
                    'reps'                 => '10',
                    'rest_interval'        => 60,
                    'order_index'          => 2,
                ],
            ],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('member_workout_plans', [
            'member_id' => $assignedMember->id,
            'plan_name' => 'Strength Routine A',
        ]);
        $this->assertDatabaseHas('member_workout_exercises', [
            'exercise_name'        => 'Barbell Squat',
            'target_muscle_group' => 'Legs',
        ]);
    }

    public function test_trainer_cannot_create_workout_plan_for_unassigned_member_returns_403(): void
    {
        [$trainerUser] = $this->createTrainerUser(['members.view', 'workouts.manage']);

        $unassignedMember = Member::create([
            'trainer_id'   => null,
            'name'         => 'Unassigned Member Two',
            'phone'        => '03009998822',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->post(route('members.workout-plans.store', $unassignedMember), [
            'plan_name'    => 'Unauthorized Plan',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response->assertStatus(403);
    }

    public function test_trainer_with_permission_can_update_workout_plan_for_assigned_member(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser(['members.view', 'workouts.manage']);

        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Member Three',
            'phone'        => '03001112266',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $plan = MemberWorkoutPlan::create([
            'member_id'    => $assignedMember->id,
            'created_by'   => $trainerUser->id,
            'plan_name'    => 'Old Workout Routine',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->put(route('workout-plans.update', $plan), [
            'plan_name'    => 'Updated Workout Routine',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
            'notes'        => 'Switched to cutting routine',
        ]);

        $response->assertRedirect();
        $this->assertEquals('Updated Workout Routine', $plan->fresh()->plan_name);
    }

    public function test_trainer_without_workouts_manage_permission_cannot_access_workout_plans_returns_403(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser(['members.view']); // no workouts.manage

        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Member Four',
            'phone'        => '03001112277',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $plan = MemberWorkoutPlan::create([
            'member_id'    => $assignedMember->id,
            'created_by'   => null,
            'plan_name'    => 'Plan A',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $this->actingAs($trainerUser)->get(route('workout-plans.index'))->assertStatus(403);
        $this->actingAs($trainerUser)->get(route('workout-plans.show', $plan))->assertStatus(403);
        $this->actingAs($trainerUser)->post(route('members.workout-plans.store', $assignedMember), [
            'plan_name'    => 'Denied Plan',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ])->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. Trainer Scoping & Permissions (Diet Plans)
    // ─────────────────────────────────────────────────────────────────────────

    public function test_trainer_with_permission_can_view_assigned_member_diet_plans(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser(['members.view', 'diets.manage']);

        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Diet Member One',
            'phone'        => '03002223311',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $dietPlan = MemberDietPlan::create([
            'member_id'       => $assignedMember->id,
            'created_by'      => $trainerUser->id,
            'plan_name'       => 'Clean Bulk Diet',
            'fitness_goal'    => 'Bulking',
            'target_calories' => 2800,
            'protein_grams'   => 180,
            'carbs_grams'     => 350,
            'fat_grams'       => 70,
            'start_date'      => now()->toDateString(),
            'status'          => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->get(route('diet-plans.show', $dietPlan));
        $response->assertStatus(200);
        $response->assertSee('Clean Bulk Diet');
    }

    public function test_trainer_cannot_view_unassigned_member_diet_plan_returns_403(): void
    {
        [$trainerUser] = $this->createTrainerUser(['members.view', 'diets.manage']);

        $unassignedMember = Member::create([
            'trainer_id'   => null,
            'name'         => 'Unassigned Diet Member',
            'phone'        => '03009998833',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $dietPlan = MemberDietPlan::create([
            'member_id'    => $unassignedMember->id,
            'created_by'   => null,
            'plan_name'    => 'Unassigned Diet',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->get(route('diet-plans.show', $dietPlan));
        $response->assertStatus(403);
    }

    public function test_trainer_with_permission_can_create_diet_plan_for_assigned_member(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser(['members.view', 'diets.manage']);

        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Diet Member Two',
            'phone'        => '03002223322',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->post(route('members.diet-plans.store', $assignedMember), [
            'plan_name'       => 'Keto Cut Plan',
            'fitness_goal'    => 'Cutting',
            'target_calories' => 2000,
            'protein_grams'   => 160,
            'carbs_grams'     => 50,
            'fat_grams'       => 120,
            'start_date'      => now()->toDateString(),
            'status'          => 'active',
            'meals'           => [
                [
                    'meal_name'     => 'Breakfast',
                    'timing'        => '08:00 AM',
                    'food_items'    => '4 eggs, avocado, black coffee',
                    'portion_size'  => 'Standard',
                    'calories'      => 550,
                    'protein_grams' => 32,
                    'carbs_grams'   => 5,
                    'fat_grams'     => 42,
                    'order_index'   => 1,
                ],
            ],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('member_diet_plans', [
            'member_id' => $assignedMember->id,
            'plan_name' => 'Keto Cut Plan',
        ]);
        $this->assertDatabaseHas('member_diet_meals', [
            'meal_name'  => 'Breakfast',
            'food_items' => '4 eggs, avocado, black coffee',
        ]);
    }

    public function test_trainer_cannot_create_diet_plan_for_unassigned_member_returns_403(): void
    {
        [$trainerUser] = $this->createTrainerUser(['members.view', 'diets.manage']);

        $unassignedMember = Member::create([
            'trainer_id'   => null,
            'name'         => 'Unassigned Diet Member Two',
            'phone'        => '03009998844',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->post(route('members.diet-plans.store', $unassignedMember), [
            'plan_name'    => 'Unauthorized Diet Plan',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response->assertStatus(403);
    }

    public function test_trainer_with_permission_can_update_diet_plan_for_assigned_member(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser(['members.view', 'diets.manage']);

        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Diet Member Three',
            'phone'        => '03002223333',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $dietPlan = MemberDietPlan::create([
            'member_id'       => $assignedMember->id,
            'created_by'      => $trainerUser->id,
            'plan_name'       => 'Initial Diet Plan',
            'fitness_goal'    => 'Bulking',
            'target_calories' => 2500,
            'protein_grams'   => 150,
            'carbs_grams'     => 300,
            'fat_grams'       => 70,
            'start_date'      => now()->toDateString(),
            'status'          => 'active',
        ]);

        $response = $this->actingAs($trainerUser)->put(route('diet-plans.update', $dietPlan), [
            'plan_name'       => 'Updated Diet Plan',
            'fitness_goal'    => 'Maintenance',
            'target_calories' => 2300,
            'protein_grams'   => 150,
            'carbs_grams'     => 250,
            'fat_grams'       => 65,
            'start_date'      => now()->toDateString(),
            'status'          => 'active',
        ]);

        $response->assertRedirect();
        $this->assertEquals('Updated Diet Plan', $dietPlan->fresh()->plan_name);
    }

    public function test_trainer_without_diets_manage_permission_cannot_access_diet_plans_returns_403(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser(['members.view']); // no diets.manage

        $assignedMember = Member::create([
            'trainer_id'   => $trainer->id,
            'name'         => 'Assigned Diet Member Four',
            'phone'        => '03002223344',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $dietPlan = MemberDietPlan::create([
            'member_id'    => $assignedMember->id,
            'created_by'   => null,
            'plan_name'    => 'Diet A',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $this->actingAs($trainerUser)->get(route('diet-plans.index'))->assertStatus(403);
        $this->actingAs($trainerUser)->get(route('diet-plans.show', $dietPlan))->assertStatus(403);
        $this->actingAs($trainerUser)->post(route('members.diet-plans.store', $assignedMember), [
            'plan_name'    => 'Denied Diet Plan',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ])->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. Receptionist Forbidden (No Access)
    // ─────────────────────────────────────────────────────────────────────────

    public function test_receptionist_cannot_access_workout_plans_or_diet_plans_returns_403(): void
    {
        $receptionist = $this->createReceptionistUser();

        $member = Member::create([
            'name'         => 'General Member',
            'phone'        => '03005556677',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $workoutPlan = MemberWorkoutPlan::create([
            'member_id'    => $member->id,
            'created_by'   => null,
            'plan_name'    => 'General Workout',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $dietPlan = MemberDietPlan::create([
            'member_id'    => $member->id,
            'created_by'   => null,
            'plan_name'    => 'General Diet',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        // Receptionist cannot access index, create, show, or edit
        $this->actingAs($receptionist)->get(route('workout-plans.index'))->assertStatus(403);
        $this->actingAs($receptionist)->get(route('diet-plans.index'))->assertStatus(403);
        $this->actingAs($receptionist)->get(route('members.workout-plans.create', $member))->assertStatus(403);
        $this->actingAs($receptionist)->get(route('members.diet-plans.create', $member))->assertStatus(403);
        $this->actingAs($receptionist)->get(route('workout-plans.show', $workoutPlan))->assertStatus(403);
        $this->actingAs($receptionist)->get(route('diet-plans.show', $dietPlan))->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. Member Portal Self-Isolation (Read-Only, Own Plans Only)
    // ─────────────────────────────────────────────────────────────────────────

    public function test_member_can_view_own_workout_and_diet_plans_on_dashboard_and_detail_route(): void
    {
        [$memberUser, $member] = $this->createMemberWithUser();

        $workoutPlan = MemberWorkoutPlan::create([
            'member_id'    => $member->id,
            'created_by'   => null,
            'plan_name'    => 'My Active Routine',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        MemberWorkoutExercise::create([
            'member_workout_plan_id' => $workoutPlan->id,
            'exercise_name'          => 'Deadlift',
            'target_muscle_group'   => 'Back',
            'sets'                   => 4,
            'reps'                   => '6-8',
            'rest_interval'          => 120,
            'order_index'            => 1,
        ]);

        $dietPlan = MemberDietPlan::create([
            'member_id'       => $member->id,
            'created_by'      => null,
            'plan_name'       => 'My Daily Nutrition',
            'fitness_goal'    => 'Bulking',
            'target_calories' => 3000,
            'protein_grams'   => 180,
            'carbs_grams'     => 400,
            'fat_grams'       => 80,
            'start_date'      => now()->toDateString(),
            'status'          => 'active',
        ]);

        MemberDietMeal::create([
            'member_diet_plan_id' => $dietPlan->id,
            'meal_name'           => 'Post-Workout Shake',
            'timing'              => '06:00 PM',
            'food_items'          => 'Whey protein, oats, banana, milk',
            'portion_size'        => '500ml',
            'calories'            => 450,
            'protein_grams'       => 40,
            'carbs_grams'         => 60,
            'fat_grams'           => 6,
            'order_index'         => 1,
        ]);

        // Dashboard preview
        $dashboardResponse = $this->actingAs($memberUser)->get(route('member.dashboard'));
        $dashboardResponse->assertStatus(200);
        $dashboardResponse->assertSee('My Active Routine');
        $dashboardResponse->assertSee('My Daily Nutrition');

        // Detail show routes
        $workoutResponse = $this->actingAs($memberUser)->get(route('workout-plans.show', $workoutPlan));
        $workoutResponse->assertStatus(200);
        $workoutResponse->assertSee('Deadlift');

        $dietResponse = $this->actingAs($memberUser)->get(route('diet-plans.show', $dietPlan));
        $dietResponse->assertStatus(200);
        $dietResponse->assertSee('Post-Workout Shake');
    }

    public function test_member_cannot_view_other_members_workout_or_diet_plan_returns_403(): void
    {
        [$memberUser1] = $this->createMemberWithUser();
        [, $member2] = $this->createMemberWithUser();

        $otherWorkout = MemberWorkoutPlan::create([
            'member_id'    => $member2->id,
            'created_by'   => null,
            'plan_name'    => 'Other Athlete Workout',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $otherDiet = MemberDietPlan::create([
            'member_id'    => $member2->id,
            'created_by'   => null,
            'plan_name'    => 'Other Athlete Diet',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $this->actingAs($memberUser1)->get(route('workout-plans.show', $otherWorkout))->assertStatus(403);
        $this->actingAs($memberUser1)->get(route('diet-plans.show', $otherDiet))->assertStatus(403);
    }

    public function test_member_cannot_create_or_edit_or_delete_workout_or_diet_plans_returns_403(): void
    {
        [$memberUser, $member] = $this->createMemberWithUser();

        $workout = MemberWorkoutPlan::create([
            'member_id'    => $member->id,
            'created_by'   => null,
            'plan_name'    => 'Own Workout',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        // Attempt create
        $this->actingAs($memberUser)->post(route('members.workout-plans.store', $member), [
            'plan_name'    => 'Member Trying To Create',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
        ])->assertStatus(403);

        // Attempt edit
        $this->actingAs($memberUser)->get(route('workout-plans.edit', $workout))->assertStatus(403);

        // Attempt update
        $this->actingAs($memberUser)->put(route('workout-plans.update', $workout), [
            'plan_name'    => 'Member Tampering',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
        ])->assertStatus(403);

        // Attempt delete
        $this->actingAs($memberUser)->delete(route('workout-plans.destroy', $workout))->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 5. Admin Full Management & Activity Logging
    // ─────────────────────────────────────────────────────────────────────────

    public function test_admin_can_manage_workout_and_diet_plans_for_any_member(): void
    {
        $admin = $this->createAdmin();
        [, $member] = $this->createMemberWithUser();

        // 1. Create Workout Plan
        $response = $this->actingAs($admin)->post(route('members.workout-plans.store', $member), [
            'plan_name'    => 'Admin Prescribed Routine',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);
        $response->assertRedirect();
        $workoutPlan = MemberWorkoutPlan::where('plan_name', 'Admin Prescribed Routine')->first();
        $this->assertNotNull($workoutPlan);

        // 2. Create Diet Plan
        $response = $this->actingAs($admin)->post(route('members.diet-plans.store', $member), [
            'plan_name'       => 'Admin Prescribed Diet',
            'fitness_goal'    => 'Bulking',
            'target_calories' => 2600,
            'start_date'      => now()->toDateString(),
            'status'          => 'active',
        ]);
        $response->assertRedirect();
        $dietPlan = MemberDietPlan::where('plan_name', 'Admin Prescribed Diet')->first();
        $this->assertNotNull($dietPlan);

        // 3. Index accessible
        $this->actingAs($admin)->get(route('workout-plans.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('diet-plans.index'))->assertStatus(200);
    }

    public function test_workout_and_diet_plan_creation_and_update_creates_activity_log(): void
    {
        $admin = $this->createAdmin();
        [, $member] = $this->createMemberWithUser();

        // Create workout
        $this->actingAs($admin)->post(route('members.workout-plans.store', $member), [
            'plan_name'    => 'Logged Routine',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $admin->id,
            'action'       => 'Workout Plan Created',
            'subject_type' => MemberWorkoutPlan::class,
        ]);

        // Create diet
        $this->actingAs($admin)->post(route('members.diet-plans.store', $member), [
            'plan_name'       => 'Logged Diet',
            'fitness_goal'    => 'Bulking',
            'target_calories' => 2500,
            'start_date'      => now()->toDateString(),
            'status'          => 'active',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id'      => $admin->id,
            'action'       => 'Diet Plan Created',
            'subject_type' => MemberDietPlan::class,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 6. Sidebar & Member List UI Guards
    // ─────────────────────────────────────────────────────────────────────────

    public function test_sidebar_shows_workout_and_diet_links_for_admin_and_permitted_trainer(): void
    {
        $admin = $this->createAdmin();
        $adminResp = $this->actingAs($admin)->get(route('dashboard'));
        $adminResp->assertSee(route('workout-plans.index'));
        $adminResp->assertSee(route('diet-plans.index'));

        [$trainerUser] = $this->createTrainerUser(['members.view', 'workouts.manage', 'diets.manage']);
        $trainerResp = $this->actingAs($trainerUser)->get(route('trainer.dashboard'));
        $trainerResp->assertSee(route('workout-plans.index'));
        $trainerResp->assertSee(route('diet-plans.index'));
    }

    public function test_sidebar_hides_workout_and_diet_links_for_receptionist_and_member(): void
    {
        $receptionist = $this->createReceptionistUser();
        $recResp = $this->actingAs($receptionist)->get(route('staff.dashboard'));
        $recResp->assertDontSee(route('workout-plans.index'));
        $recResp->assertDontSee(route('diet-plans.index'));

        [$memberUser] = $this->createMemberWithUser();
        $memResp = $this->actingAs($memberUser)->get(route('member.dashboard'));
        $memResp->assertDontSee(route('workout-plans.index'));
        $memResp->assertDontSee(route('diet-plans.index'));
    }

    public function test_members_list_hides_edit_button_for_user_without_members_edit_permission(): void
    {
        [$trainerUser] = $this->createTrainerUser(['members.view']); // Has members.view but NOT members.edit
        [, $member] = $this->createMemberWithUser();

        $response = $this->actingAs($trainerUser)->get(route('members.index'));
        $response->assertStatus(200);
        $response->assertDontSee(route('members.edit', $member));

        // Admin sees the edit button
        $admin = $this->createAdmin();
        $adminResp = $this->actingAs($admin)->get(route('members.index'));
        $adminResp->assertSee(route('members.edit', $member));
    }

    public function test_members_show_page_displays_workout_and_diet_sections(): void
    {
        $admin = $this->createAdmin();
        [, $member] = $this->createMemberWithUser();

        $response = $this->actingAs($admin)->get(route('members.show', $member));
        $response->assertStatus(200);
        $response->assertSee('Workout Plans');
        $response->assertSee('Diet & Nutrition Plans');
    }

    public function test_receptionist_viewing_member_show_page_does_not_see_workout_or_diet_cards_or_data(): void
    {
        $receptionist = $this->createReceptionistUser(['members.view']);
        [, $member] = $this->createMemberWithUser();

        MemberWorkoutPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Secret Bulking Routine',
            'fitness_goal' => 'Bulking',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        MemberDietPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Secret Keto Nutrition',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $response = $this->actingAs($receptionist)->get(route('members.show', $member));
        $response->assertStatus(200);
        $response->assertDontSee('Workout Plans');
        $response->assertDontSee('Diet & Nutrition Plans');
        $response->assertDontSee('Secret Bulking Routine');
        $response->assertDontSee('Secret Keto Nutrition');
    }

    public function test_if_workout_plan_store_or_update_fails_midway_previous_active_plan_stays_active(): void
    {
        $admin = $this->createAdmin();
        [, $member] = $this->createMemberWithUser();

        $existingActivePlan = MemberWorkoutPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Existing Active Workout',
            'fitness_goal' => 'Maintenance',
            'start_date'   => now()->subMonth()->toDateString(),
            'status'       => 'active',
        ]);

        // 1. Simulate failure during store (e.g. invalid exercise insertion causing exception)
        // Listen to saving/creating event to force an exception after the active status update
        \App\Models\MemberWorkoutExercise::saving(function () {
            throw new \RuntimeException('Simulated exercise failure');
        });

        try {
            $this->actingAs($admin)->post(route('members.workout-plans.store', $member), [
                'plan_name'    => 'Failing New Plan',
                'fitness_goal' => 'Bulking',
                'start_date'   => now()->toDateString(),
                'status'       => 'active',
                'exercises'    => [
                    [
                        'exercise_name'       => 'Barbell Curl',
                        'target_muscle_group' => 'Arms',
                        'sets'                => 3,
                        'reps'                => '10',
                    ],
                ],
            ]);
        } catch (\RuntimeException $e) {
            // expected exception
        }

        // Previous plan must still be active
        $this->assertEquals('active', $existingActivePlan->fresh()->status);
        $this->assertDatabaseMissing('member_workout_plans', ['plan_name' => 'Failing New Plan']);

        // 2. Simulate failure during update of an inactive plan to active
        $inactivePlan = MemberWorkoutPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Inactive Plan To Activate',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'inactive',
        ]);

        try {
            $this->actingAs($admin)->put(route('workout-plans.update', $inactivePlan), [
                'plan_name'    => 'Activating Plan But Failing Exercise',
                'fitness_goal' => 'Cutting',
                'start_date'   => now()->toDateString(),
                'status'       => 'active',
                'exercises'    => [
                    [
                        'exercise_name'       => 'Deadlift',
                        'target_muscle_group' => 'Back',
                        'sets'                => 4,
                        'reps'                => '8',
                    ],
                ],
            ]);
        } catch (\RuntimeException $e) {
            // expected exception
        }

        $this->assertEquals('active', $existingActivePlan->fresh()->status);
        $this->assertEquals('inactive', $inactivePlan->fresh()->status);
    }

    public function test_if_diet_plan_store_or_update_fails_midway_previous_active_plan_stays_active(): void
    {
        $admin = $this->createAdmin();
        [, $member] = $this->createMemberWithUser();

        $existingActiveDiet = MemberDietPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Existing Active Diet',
            'fitness_goal' => 'Maintenance',
            'start_date'   => now()->subMonth()->toDateString(),
            'status'       => 'active',
        ]);

        // 1. Simulate failure during store
        \App\Models\MemberDietMeal::saving(function () {
            throw new \RuntimeException('Simulated meal failure');
        });

        try {
            $this->actingAs($admin)->post(route('members.diet-plans.store', $member), [
                'plan_name'    => 'Failing New Diet',
                'fitness_goal' => 'Bulking',
                'start_date'   => now()->toDateString(),
                'status'       => 'active',
                'meals'        => [
                    [
                        'meal_name'  => 'Breakfast',
                        'food_items' => 'Eggs and toast',
                    ],
                ],
            ]);
        } catch (\RuntimeException $e) {
            // expected exception
        }

        $this->assertEquals('active', $existingActiveDiet->fresh()->status);
        $this->assertDatabaseMissing('member_diet_plans', ['plan_name' => 'Failing New Diet']);

        // 2. Simulate failure during update of an inactive plan to active
        $inactiveDiet = MemberDietPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Inactive Diet To Activate',
            'fitness_goal' => 'Cutting',
            'start_date'   => now()->toDateString(),
            'status'       => 'inactive',
        ]);

        try {
            $this->actingAs($admin)->put(route('diet-plans.update', $inactiveDiet), [
                'plan_name'    => 'Activating Diet But Failing Meal',
                'fitness_goal' => 'Cutting',
                'start_date'   => now()->toDateString(),
                'status'       => 'active',
                'meals'        => [
                    [
                        'meal_name'  => 'Dinner',
                        'food_items' => 'Chicken salad',
                    ],
                ],
            ]);
        } catch (\RuntimeException $e) {
            // expected exception
        }

        $this->assertEquals('active', $existingActiveDiet->fresh()->status);
        $this->assertEquals('inactive', $inactiveDiet->fresh()->status);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 7. Member Portal Muscle-Group Labels & Detail Back Navigation
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Helper: assert muscle-group pill contrast and responsive layout for a given theme.
     */
    private function assertWorkoutMuscleLabelsReadableInTheme(string $theme): void
    {
        GymSetting::first()->update(['theme' => $theme]);
        [$memberUser, $member] = $this->createMemberWithUser();

        $workoutPlan = MemberWorkoutPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Upper Body Split',
            'fitness_goal' => 'Hypertrophy',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $exercises = [
            ['Bench Press', 'Chest', 1],
            ['Overhead Press', 'Shoulders', 2],
            ['Barbell Curl', 'Arms', 3],
        ];

        foreach ($exercises as [$name, $muscle, $order]) {
            MemberWorkoutExercise::create([
                'member_workout_plan_id' => $workoutPlan->id,
                'exercise_name'          => $name,
                'target_muscle_group'   => $muscle,
                'sets'                   => 3,
                'reps'                   => '10',
                'order_index'            => $order,
            ]);
        }

        $response = $this->actingAs($memberUser)->get(route('member.dashboard'));
        $response->assertStatus(200);
        $response->assertSee('data-theme="' . $theme . '"', false);

        $html = $response->getContent();
        $this->assertStringNotContainsString('bg-gray-200/60', $html);

        foreach (['Chest', 'Shoulders', 'Arms'] as $muscleGroup) {
            $response->assertSee($muscleGroup);
            $matched = preg_match(
                '/<span[^>]*class="([^"]*)"[^>]*>\s*' . preg_quote($muscleGroup, '/') . '\s*<\/span>/s',
                $html,
                $badgeMatch
            );
            $this->assertSame(1, $matched, "Expected badge span for {$muscleGroup}.");

            $badgeClasses = preg_split('/\s+/', trim($badgeMatch[1]));
            $this->assertContains('bg-purple-100', $badgeClasses);
            $this->assertContains('text-purple-700', $badgeClasses);
            $this->assertContains('rounded-full', $badgeClasses);
            $this->assertNotContains('text-gray-500', $badgeClasses);
            $this->assertNotContains('bg-gray-200/60', $badgeClasses);
        }

        $this->assertMatchesRegularExpression(
            '/<div[^>]*class="[^"]*\bflex-wrap\b[^"]*"[^>]*>.*?Chest.*?<\/div>\s*<span[^>]*class="[^"]*\bshrink-0\b[^"]*"[^>]*>\s*3 sets × 10\s*<\/span>/s',
            $html
        );
    }

    /**
     * Helper: create a member, workout plan, and diet plan optionally assigned to a trainer.
     *
     * @return array{0: User, 1: Member, 2: MemberWorkoutPlan, 3: MemberDietPlan}
     */
    private function createMemberPlansForNavigation(?Trainer $trainer = null): array
    {
        [$memberUser, $member] = $this->createMemberWithUser(
            $trainer ? ['trainer_id' => $trainer->id] : []
        );

        $workoutPlan = MemberWorkoutPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Navigation Check Workout',
            'fitness_goal' => 'Strength',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        MemberWorkoutExercise::create([
            'member_workout_plan_id' => $workoutPlan->id,
            'exercise_name'          => 'Bench Press',
            'target_muscle_group'   => 'Chest',
            'sets'                   => 4,
            'reps'                   => '8',
            'order_index'            => 1,
        ]);

        $dietPlan = MemberDietPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Navigation Check Diet',
            'fitness_goal' => 'Strength',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        return [$memberUser, $member, $workoutPlan, $dietPlan];
    }

    /**
     * Helper: assert expected back-link URL and text for workout and diet detail routes.
     */
    private function assertPlanDetailBackNavigation(
        User $actor,
        Member $member,
        MemberWorkoutPlan $workoutPlan,
        MemberDietPlan $dietPlan,
        string $expectedUrl,
        string $expectedLabel,
        string $forbiddenUrl,
        string $forbiddenLabel,
        array $query = []
    ): void {
        foreach ([
            route('workout-plans.show', array_merge(['workoutPlan' => $workoutPlan], $query)),
            route('diet-plans.show', array_merge(['dietPlan' => $dietPlan], $query)),
        ] as $detailUrl) {
            $response = $this->actingAs($actor)->get($detailUrl);
            $response->assertStatus(200);

            $html = $response->getContent();
            $this->assertMatchesRegularExpression(
                '/<a\s+href="' . preg_quote($expectedUrl, '/') . '"[^>]*>(?:(?!<\/a>).)*?' . preg_quote($expectedLabel, '/') . '\s*<\/a>/s',
                $html
            );

            $response->assertDontSee('href="' . $forbiddenUrl . '"', false);
            $response->assertDontSee($forbiddenLabel);

            if (str_contains($detailUrl, '/workout-plans/')) {
                $this->assertMatchesRegularExpression(
                    '/<span[^>]*class="[^"]*\bbg-purple-100\b[^"]*\btext-purple-700\b[^"]*\bwhitespace-nowrap\b[^"]*"[^>]*>\s*Chest\s*<\/span>/s',
                    $html
                );
            }
        }
    }

    public function test_member_dashboard_workout_muscle_group_labels_use_readable_high_contrast_badges_in_dark_theme(): void
    {
        $this->assertWorkoutMuscleLabelsReadableInTheme('dark');
    }

    public function test_member_dashboard_workout_muscle_group_labels_use_readable_high_contrast_badges_in_light_theme(): void
    {
        $this->assertWorkoutMuscleLabelsReadableInTheme('light');
    }

    public function test_member_plan_detail_back_links_navigate_to_member_dashboard_and_keep_members_show_blocked(): void
    {
        [$memberUser, $member, $workoutPlan, $dietPlan] = $this->createMemberPlansForNavigation();

        $this->assertPlanDetailBackNavigation(
            $memberUser,
            $member,
            $workoutPlan,
            $dietPlan,
            route('member.dashboard'),
            'Back to Dashboard',
            route('members.show', $member),
            'Back to Member',
            ['return_to' => route('members.show', $member)]
        );

        $this->actingAs($memberUser)->get(route('member.dashboard'))->assertStatus(200);
        $this->actingAs($memberUser)->get(route('members.show', $member))->assertStatus(403);
    }

    public function test_admin_and_authorized_trainer_preserve_back_to_member_navigation_on_plan_details(): void
    {
        $admin = $this->createAdmin();
        [$trainerUser, $trainer] = $this->createTrainerUser(['members.view', 'workouts.manage', 'diets.manage']);
        [, $member, $workoutPlan, $dietPlan] = $this->createMemberPlansForNavigation($trainer);

        foreach ([$admin, $trainerUser] as $staffUser) {
            $this->assertPlanDetailBackNavigation(
                $staffUser,
                $member,
                $workoutPlan,
                $dietPlan,
                route('members.show', $member),
                'Back to Member',
                route('member.dashboard'),
                'Back to Dashboard'
            );

            $this->actingAs($staffUser)->get(route('members.show', $member))->assertStatus(200);
        }
    }

    public function test_trainer_without_members_view_navigates_back_to_trainer_dashboard_from_plan_details(): void
    {
        [$trainerUser, $trainer] = $this->createTrainerUser(['workouts.manage', 'diets.manage']);
        [, $member, $workoutPlan, $dietPlan] = $this->createMemberPlansForNavigation($trainer);

        $this->assertPlanDetailBackNavigation(
            $trainerUser,
            $member,
            $workoutPlan,
            $dietPlan,
            route('trainer.dashboard'),
            'Back to Dashboard',
            route('members.show', $member),
            'Back to Member'
        );

        $this->actingAs($trainerUser)->get(route('trainer.dashboard'))->assertStatus(200);
        $this->actingAs($trainerUser)->get(route('members.show', $member))->assertStatus(403);
    }
}
