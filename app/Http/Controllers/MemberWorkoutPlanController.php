<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\MemberWorkoutExercise;
use App\Models\MemberWorkoutPlan;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberWorkoutPlanController extends Controller
{
    protected function authorizeManage(Member $member): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(401);
        }
        if ($user->isAdmin()) {
            return;
        }
        if ($user->isTrainer()) {
            if (! $user->hasPermission('workouts.manage')) {
                abort(403, 'Permission denied.');
            }
            if ($member->trainer_id !== $user->trainer?->id) {
                abort(403, 'Unauthorized action. Trainer is not assigned to this member.');
            }
            return;
        }
        abort(403, 'Unauthorized action.');
    }

    protected function authorizeView(MemberWorkoutPlan $workoutPlan): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(401);
        }
        if ($user->isAdmin()) {
            return;
        }
        if ($user->isTrainer()) {
            if (! $user->hasPermission('workouts.manage')) {
                abort(403, 'Permission denied.');
            }
            if ($workoutPlan->member->trainer_id !== $user->trainer?->id) {
                abort(403, 'Unauthorized action.');
            }
            return;
        }
        if ($user->isMember()) {
            if ($workoutPlan->member->user_id !== $user->id) {
                abort(403, 'Unauthorized action.');
            }
            return;
        }
        abort(403, 'Unauthorized action.');
    }

    public function index(Request $request): View
    {
        $user = auth()->user();
        if (! $user || $user->isReceptionist() || $user->isMember()) {
            abort(403, 'Unauthorized action.');
        }

        if ($user->isTrainer()) {
            if (! $user->hasPermission('workouts.manage')) {
                abort(403, 'Permission denied.');
            }
            $trainerId = $user->trainer?->id;
            $plans = MemberWorkoutPlan::whereHas('member', function ($q) use ($trainerId) {
                $q->where('trainer_id', $trainerId);
            })->with(['member', 'creator', 'exercises'])->latest('start_date')->paginate(15);
        } else {
            $plans = MemberWorkoutPlan::with(['member', 'creator', 'exercises'])->latest('start_date')->paginate(15);
        }

        return view('workout-plans.index', compact('plans'));
    }

    public function create(Member $member): View
    {
        $this->authorizeManage($member);

        return view('workout-plans.create', compact('member'));
    }

    public function store(Request $request, Member $member): RedirectResponse
    {
        $this->authorizeManage($member);

        $validated = $request->validate([
            'plan_name'                        => 'required|string|max:150',
            'fitness_goal'                     => 'required|string|max:50',
            'start_date'                       => 'required|date',
            'end_date'                         => 'nullable|date|after_or_equal:start_date',
            'status'                           => 'required|in:active,completed,inactive',
            'notes'                            => 'nullable|string|max:1000',
            'exercises'                        => 'nullable|array',
            'exercises.*.exercise_name'        => 'required_with:exercises|string|max:150',
            'exercises.*.target_muscle_group'  => 'required_with:exercises|string|max:50',
            'exercises.*.sets'                 => 'nullable|integer|min:1|max:50',
            'exercises.*.reps'                 => 'nullable|string|max:50',
            'exercises.*.rest_interval'        => 'nullable|integer|min:0|max:600',
            'exercises.*.order_index'          => 'nullable|integer|min:0',
        ]);

        $workoutPlan = DB::transaction(function () use ($validated, $member) {
            if ($validated['status'] === 'active') {
                $member->workoutPlans()->where('status', 'active')->update(['status' => 'inactive']);
            }

            $workoutPlan = MemberWorkoutPlan::create([
                'member_id'    => $member->id,
                'created_by'   => auth()->id(),
                'plan_name'    => $validated['plan_name'],
                'fitness_goal' => $validated['fitness_goal'],
                'start_date'   => $validated['start_date'],
                'end_date'     => $validated['end_date'] ?? null,
                'status'       => $validated['status'],
                'notes'        => $validated['notes'] ?? null,
            ]);

            if (!empty($validated['exercises'])) {
                foreach ($validated['exercises'] as $index => $exData) {
                    if (empty($exData['exercise_name'])) {
                        continue;
                    }
                    MemberWorkoutExercise::create([
                        'member_workout_plan_id' => $workoutPlan->id,
                        'exercise_name'          => $exData['exercise_name'],
                        'target_muscle_group'   => $exData['target_muscle_group'] ?? 'General',
                        'sets'                   => !empty($exData['sets']) ? (int) $exData['sets'] : 3,
                        'reps'                   => !empty($exData['reps']) ? (string) $exData['reps'] : '10',
                        'rest_interval'          => isset($exData['rest_interval']) ? (int) $exData['rest_interval'] : null,
                        'order_index'            => isset($exData['order_index']) ? (int) $exData['order_index'] : $index + 1,
                    ]);
                }
            }

            return $workoutPlan;
        });

        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => 'Workout Plan Created',
            'description'  => "Created workout plan \"{$workoutPlan->plan_name}\" for member {$member->name}.",
            'subject_type' => MemberWorkoutPlan::class,
            'subject_id'   => $workoutPlan->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        return redirect()->route('members.show', $member)->with('success', __('Workout plan created successfully.'));
    }

    public function show(MemberWorkoutPlan $workoutPlan): View
    {
        $this->authorizeView($workoutPlan);

        $workoutPlan->load(['member.trainer', 'creator', 'exercises']);

        return view('workout-plans.show', compact('workoutPlan'));
    }

    public function edit(MemberWorkoutPlan $workoutPlan): View
    {
        $this->authorizeManage($workoutPlan->member);

        $workoutPlan->load(['member', 'exercises']);

        return view('workout-plans.edit', compact('workoutPlan'));
    }

    public function update(Request $request, MemberWorkoutPlan $workoutPlan): RedirectResponse
    {
        $this->authorizeManage($workoutPlan->member);

        $validated = $request->validate([
            'plan_name'                        => 'required|string|max:150',
            'fitness_goal'                     => 'required|string|max:50',
            'start_date'                       => 'required|date',
            'end_date'                         => 'nullable|date|after_or_equal:start_date',
            'status'                           => 'required|in:active,completed,inactive',
            'notes'                            => 'nullable|string|max:1000',
            'exercises'                        => 'nullable|array',
            'exercises.*.exercise_name'        => 'required_with:exercises|string|max:150',
            'exercises.*.target_muscle_group'  => 'required_with:exercises|string|max:50',
            'exercises.*.sets'                 => 'nullable|integer|min:1|max:50',
            'exercises.*.reps'                 => 'nullable|string|max:50',
            'exercises.*.rest_interval'        => 'nullable|integer|min:0|max:600',
            'exercises.*.order_index'          => 'nullable|integer|min:0',
        ]);

        DB::transaction(function () use ($validated, $workoutPlan) {
            if ($validated['status'] === 'active' && $workoutPlan->status !== 'active') {
                $workoutPlan->member->workoutPlans()
                    ->where('id', '!=', $workoutPlan->id)
                    ->where('status', 'active')
                    ->update(['status' => 'inactive']);
            }

            $workoutPlan->update([
                'plan_name'    => $validated['plan_name'],
                'fitness_goal' => $validated['fitness_goal'],
                'start_date'   => $validated['start_date'],
                'end_date'     => $validated['end_date'] ?? null,
                'status'       => $validated['status'],
                'notes'        => $validated['notes'] ?? null,
            ]);

            if (isset($validated['exercises'])) {
                $workoutPlan->exercises()->delete();
                foreach ($validated['exercises'] as $index => $exData) {
                    if (empty($exData['exercise_name'])) {
                        continue;
                    }
                    MemberWorkoutExercise::create([
                        'member_workout_plan_id' => $workoutPlan->id,
                        'exercise_name'          => $exData['exercise_name'],
                        'target_muscle_group'   => $exData['target_muscle_group'] ?? 'General',
                        'sets'                   => !empty($exData['sets']) ? (int) $exData['sets'] : 3,
                        'reps'                   => !empty($exData['reps']) ? (string) $exData['reps'] : '10',
                        'rest_interval'          => isset($exData['rest_interval']) ? (int) $exData['rest_interval'] : null,
                        'order_index'            => isset($exData['order_index']) ? (int) $exData['order_index'] : $index + 1,
                    ]);
                }
            }
        });

        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => 'Workout Plan Updated',
            'description'  => "Updated workout plan \"{$workoutPlan->plan_name}\" for member {$workoutPlan->member->name}.",
            'subject_type' => MemberWorkoutPlan::class,
            'subject_id'   => $workoutPlan->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        return redirect()->route('members.show', $workoutPlan->member)->with('success', __('Workout plan updated successfully.'));
    }

    public function destroy(MemberWorkoutPlan $workoutPlan): RedirectResponse
    {
        $this->authorizeManage($workoutPlan->member);

        $member = $workoutPlan->member;
        $name = $workoutPlan->plan_name;
        $workoutPlan->delete();

        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => 'Workout Plan Deleted',
            'description'  => "Deleted workout plan \"{$name}\" for member {$member->name}.",
            'subject_type' => MemberWorkoutPlan::class,
            'subject_id'   => $workoutPlan->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        return redirect()->route('members.show', $member)->with('success', __('Workout plan deleted successfully.'));
    }
}

