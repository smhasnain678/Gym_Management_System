<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MemberDietPlan;
use App\Models\MemberWorkoutPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ReceptionistPlanRoutesBlockedTest extends TestCase
{
    use RefreshDatabase;

    private function createReceptionist(): User
    {
        $user = User::factory()->create([
            'role'      => 'receptionist',
            'is_active' => true,
        ]);

        $permissions = [
            'members.view',
            'members.create',
            'members.edit',
            'attendance.view',
            'attendance.add',
            'fees.view',
            'fees.collect',
        ];

        foreach ($permissions as $perm) {
            $user->givePermission($perm);
        }

        return $user;
    }

    public function test_every_workout_and_diet_plan_route_returns_403_for_receptionist(): void
    {
        $receptionist = $this->createReceptionist();

        $member = Member::create([
            'name'         => 'Test Member',
            'phone'        => '03001234567',
            'gender'       => 'male',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $workoutPlan = MemberWorkoutPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Strength Routine',
            'fitness_goal' => 'Muscle Gain',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $dietPlan = MemberDietPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Keto Routine',
            'fitness_goal' => 'Weight Loss',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        // Explicit list of all 14 plan routes with their HTTP verbs and sample payloads
        $planRoutes = [
            // Workout plans
            ['GET', route('workout-plans.index'), []],
            ['GET', route('members.workout-plans.create', $member), []],
            ['POST', route('members.workout-plans.store', $member), ['plan_name' => 'Attempt', 'fitness_goal' => 'Fit', 'start_date' => now()->toDateString(), 'status' => 'active']],
            ['GET', route('workout-plans.show', $workoutPlan), []],
            ['GET', route('workout-plans.edit', $workoutPlan), []],
            ['PUT', route('workout-plans.update', $workoutPlan), ['plan_name' => 'Attempt', 'fitness_goal' => 'Fit', 'start_date' => now()->toDateString(), 'status' => 'active']],
            ['DELETE', route('workout-plans.destroy', $workoutPlan), []],

            // Diet plans
            ['GET', route('diet-plans.index'), []],
            ['GET', route('members.diet-plans.create', $member), []],
            ['POST', route('members.diet-plans.store', $member), ['plan_name' => 'Attempt', 'fitness_goal' => 'Fit', 'start_date' => now()->toDateString(), 'status' => 'active']],
            ['GET', route('diet-plans.show', $dietPlan), []],
            ['GET', route('diet-plans.edit', $dietPlan), []],
            ['PUT', route('diet-plans.update', $dietPlan), ['plan_name' => 'Attempt', 'fitness_goal' => 'Fit', 'start_date' => now()->toDateString(), 'status' => 'active']],
            ['DELETE', route('diet-plans.destroy', $dietPlan), []],
        ];

        foreach ($planRoutes as [$method, $url, $payload]) {
            $response = match ($method) {
                'GET'    => $this->actingAs($receptionist)->get($url),
                'POST'   => $this->actingAs($receptionist)->post($url, $payload),
                'PUT'    => $this->actingAs($receptionist)->put($url, $payload),
                'DELETE' => $this->actingAs($receptionist)->delete($url),
            };

            $this->assertSame(
                403,
                $response->status(),
                "Route [{$method} {$url}] did not return 403 Forbidden for Receptionist (got {$response->status()})."
            );
        }
    }

    public function test_route_collection_audit_ensures_all_registered_plan_routes_block_receptionist(): void
    {
        $receptionist = $this->createReceptionist();

        $member = Member::create([
            'name'         => 'Audit Member',
            'phone'        => '03009999999',
            'gender'       => 'female',
            'joining_date' => now()->toDateString(),
            'status'       => 'active',
        ]);

        $workoutPlan = MemberWorkoutPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Audit Workout',
            'fitness_goal' => 'Endurance',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $dietPlan = MemberDietPlan::create([
            'member_id'    => $member->id,
            'plan_name'    => 'Audit Diet',
            'fitness_goal' => 'Endurance',
            'start_date'   => now()->toDateString(),
            'status'       => 'active',
        ]);

        $registeredPlanRoutes = collect(Route::getRoutes())->filter(function ($route) {
            $uri = $route->uri();
            return str_contains($uri, 'workout-plan') || str_contains($uri, 'diet-plan');
        });

        $this->assertGreaterThanOrEqual(14, $registeredPlanRoutes->count());

        foreach ($registeredPlanRoutes as $route) {
            $methods = array_diff($route->methods(), ['HEAD']);
            $method = reset($methods);

            // Replace parameters with actual model IDs
            $uri = str_replace(
                ['{member}', '{workoutPlan}', '{dietPlan}'],
                [$member->id, $workoutPlan->id, $dietPlan->id],
                $route->uri()
            );

            $url = url($uri);

            $response = match ($method) {
                'GET'    => $this->actingAs($receptionist)->get($url),
                'POST'   => $this->actingAs($receptionist)->post($url, []),
                'PUT'    => $this->actingAs($receptionist)->put($url, []),
                'PATCH'  => $this->actingAs($receptionist)->patch($url, []),
                'DELETE' => $this->actingAs($receptionist)->delete($url),
                default  => null,
            };

            if ($response) {
                $this->assertSame(
                    403,
                    $response->status(),
                    "Route [{$method} {$uri}] did not return 403 Forbidden for Receptionist (got {$response->status()})."
                );
            }
        }
    }
}
