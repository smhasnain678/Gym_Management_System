<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\MemberDietMeal;
use App\Models\MemberDietPlan;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberDietPlanController extends Controller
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
            if (! $user->hasPermission('diets.manage')) {
                abort(403, 'Permission denied.');
            }
            if ($member->trainer_id !== $user->trainer?->id) {
                abort(403, 'Unauthorized action. Trainer is not assigned to this member.');
            }
            return;
        }
        abort(403, 'Unauthorized action.');
    }

    protected function authorizeView(MemberDietPlan $dietPlan): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(401);
        }
        if ($user->isAdmin()) {
            return;
        }
        if ($user->isTrainer()) {
            if (! $user->hasPermission('diets.manage')) {
                abort(403, 'Permission denied.');
            }
            if ($dietPlan->member->trainer_id !== $user->trainer?->id) {
                abort(403, 'Unauthorized action.');
            }
            return;
        }
        if ($user->isMember()) {
            if ($dietPlan->member->user_id !== $user->id) {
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
            if (! $user->hasPermission('diets.manage')) {
                abort(403, 'Permission denied.');
            }
            $trainerId = $user->trainer?->id;
            $plans = MemberDietPlan::whereHas('member', function ($q) use ($trainerId) {
                $q->where('trainer_id', $trainerId);
            })->with(['member', 'creator', 'meals'])->latest('start_date')->paginate(15);
        } else {
            $plans = MemberDietPlan::with(['member', 'creator', 'meals'])->latest('start_date')->paginate(15);
        }

        return view('diet-plans.index', compact('plans'));
    }

    public function create(Member $member): View
    {
        $this->authorizeManage($member);

        return view('diet-plans.create', compact('member'));
    }

    public function store(Request $request, Member $member): RedirectResponse
    {
        $this->authorizeManage($member);

        $validated = $request->validate([
            'plan_name'             => 'required|string|max:150',
            'fitness_goal'          => 'required|string|max:50',
            'target_calories'       => 'nullable|integer|min:0|max:10000',
            'protein_grams'         => 'nullable|integer|min:0|max:1000',
            'carbs_grams'           => 'nullable|integer|min:0|max:1000',
            'fat_grams'             => 'nullable|integer|min:0|max:1000',
            'start_date'            => 'required|date',
            'end_date'              => 'nullable|date|after_or_equal:start_date',
            'status'                => 'required|in:active,completed,inactive',
            'notes'                 => 'nullable|string|max:1000',
            'meals'                 => 'nullable|array',
            'meals.*.meal_name'     => 'required_with:meals|string|max:100',
            'meals.*.timing'        => 'nullable|string|max:50',
            'meals.*.food_items'    => 'nullable|string|max:1000',
            'meals.*.portion_size'  => 'nullable|string|max:150',
            'meals.*.calories'      => 'nullable|integer|min:0',
            'meals.*.protein_grams' => 'nullable|integer|min:0',
            'meals.*.carbs_grams'   => 'nullable|integer|min:0',
            'meals.*.fat_grams'     => 'nullable|integer|min:0',
            'meals.*.order_index'   => 'nullable|integer|min:0',
        ]);

        $dietPlan = DB::transaction(function () use ($validated, $member) {
            if ($validated['status'] === 'active') {
                $member->dietPlans()->where('status', 'active')->update(['status' => 'inactive']);
            }

            $dietPlan = MemberDietPlan::create([
                'member_id'       => $member->id,
                'created_by'      => auth()->id(),
                'plan_name'       => $validated['plan_name'],
                'fitness_goal'    => $validated['fitness_goal'],
                'target_calories' => $validated['target_calories'] ?? null,
                'protein_grams'   => $validated['protein_grams'] ?? null,
                'carbs_grams'     => $validated['carbs_grams'] ?? null,
                'fat_grams'       => $validated['fat_grams'] ?? null,
                'start_date'      => $validated['start_date'],
                'end_date'        => $validated['end_date'] ?? null,
                'status'          => $validated['status'],
                'notes'           => $validated['notes'] ?? null,
            ]);

            if (!empty($validated['meals'])) {
                foreach ($validated['meals'] as $index => $mealData) {
                    if (empty($mealData['meal_name'])) {
                        continue;
                    }
                    MemberDietMeal::create([
                        'member_diet_plan_id' => $dietPlan->id,
                        'meal_name'           => $mealData['meal_name'],
                        'timing'              => $mealData['timing'] ?? null,
                        'food_items'          => $mealData['food_items'] ?? null,
                        'portion_size'        => $mealData['portion_size'] ?? null,
                        'calories'            => isset($mealData['calories']) ? (int) $mealData['calories'] : null,
                        'protein_grams'       => isset($mealData['protein_grams']) ? (int) $mealData['protein_grams'] : null,
                        'carbs_grams'         => isset($mealData['carbs_grams']) ? (int) $mealData['carbs_grams'] : null,
                        'fat_grams'           => isset($mealData['fat_grams']) ? (int) $mealData['fat_grams'] : null,
                        'order_index'         => isset($mealData['order_index']) ? (int) $mealData['order_index'] : $index + 1,
                    ]);
                }
            }

            return $dietPlan;
        });

        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => 'Diet Plan Created',
            'description'  => "Created diet plan \"{$dietPlan->plan_name}\" for member {$member->name}.",
            'subject_type' => MemberDietPlan::class,
            'subject_id'   => $dietPlan->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        return redirect()->route('members.show', $member)->with('success', __('Diet plan created successfully.'));
    }

    public function show(MemberDietPlan $dietPlan): View
    {
        $this->authorizeView($dietPlan);

        $dietPlan->load(['member.trainer', 'creator', 'meals']);

        return view('diet-plans.show', compact('dietPlan'));
    }

    public function edit(MemberDietPlan $dietPlan): View
    {
        $this->authorizeManage($dietPlan->member);

        $dietPlan->load(['member', 'meals']);

        return view('diet-plans.edit', compact('dietPlan'));
    }

    public function update(Request $request, MemberDietPlan $dietPlan): RedirectResponse
    {
        $this->authorizeManage($dietPlan->member);

        $validated = $request->validate([
            'plan_name'             => 'required|string|max:150',
            'fitness_goal'          => 'required|string|max:50',
            'target_calories'       => 'nullable|integer|min:0|max:10000',
            'protein_grams'         => 'nullable|integer|min:0|max:1000',
            'carbs_grams'           => 'nullable|integer|min:0|max:1000',
            'fat_grams'             => 'nullable|integer|min:0|max:1000',
            'start_date'            => 'required|date',
            'end_date'              => 'nullable|date|after_or_equal:start_date',
            'status'                => 'required|in:active,completed,inactive',
            'notes'                 => 'nullable|string|max:1000',
            'meals'                 => 'nullable|array',
            'meals.*.meal_name'     => 'required_with:meals|string|max:100',
            'meals.*.timing'        => 'nullable|string|max:50',
            'meals.*.food_items'    => 'nullable|string|max:1000',
            'meals.*.portion_size'  => 'nullable|string|max:150',
            'meals.*.calories'      => 'nullable|integer|min:0',
            'meals.*.protein_grams' => 'nullable|integer|min:0',
            'meals.*.carbs_grams'   => 'nullable|integer|min:0',
            'meals.*.fat_grams'     => 'nullable|integer|min:0',
            'meals.*.order_index'   => 'nullable|integer|min:0',
        ]);

        DB::transaction(function () use ($validated, $dietPlan) {
            if ($validated['status'] === 'active' && $dietPlan->status !== 'active') {
                $dietPlan->member->dietPlans()
                    ->where('id', '!=', $dietPlan->id)
                    ->where('status', 'active')
                    ->update(['status' => 'inactive']);
            }

            $dietPlan->update([
                'plan_name'       => $validated['plan_name'],
                'fitness_goal'    => $validated['fitness_goal'],
                'target_calories' => $validated['target_calories'] ?? null,
                'protein_grams'   => $validated['protein_grams'] ?? null,
                'carbs_grams'     => $validated['carbs_grams'] ?? null,
                'fat_grams'       => $validated['fat_grams'] ?? null,
                'start_date'      => $validated['start_date'],
                'end_date'        => $validated['end_date'] ?? null,
                'status'          => $validated['status'],
                'notes'           => $validated['notes'] ?? null,
            ]);

            if (isset($validated['meals'])) {
                $dietPlan->meals()->delete();
                foreach ($validated['meals'] as $index => $mealData) {
                    if (empty($mealData['meal_name'])) {
                        continue;
                    }
                    MemberDietMeal::create([
                        'member_diet_plan_id' => $dietPlan->id,
                        'meal_name'           => $mealData['meal_name'],
                        'timing'              => $mealData['timing'] ?? null,
                        'food_items'          => $mealData['food_items'] ?? null,
                        'portion_size'        => $mealData['portion_size'] ?? null,
                        'calories'            => isset($mealData['calories']) ? (int) $mealData['calories'] : null,
                        'protein_grams'       => isset($mealData['protein_grams']) ? (int) $mealData['protein_grams'] : null,
                        'carbs_grams'         => isset($mealData['carbs_grams']) ? (int) $mealData['carbs_grams'] : null,
                        'fat_grams'           => isset($mealData['fat_grams']) ? (int) $mealData['fat_grams'] : null,
                        'order_index'         => isset($mealData['order_index']) ? (int) $mealData['order_index'] : $index + 1,
                    ]);
                }
            }
        });

        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => 'Diet Plan Updated',
            'description'  => "Updated diet plan \"{$dietPlan->plan_name}\" for member {$dietPlan->member->name}.",
            'subject_type' => MemberDietPlan::class,
            'subject_id'   => $dietPlan->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        return redirect()->route('members.show', $dietPlan->member)->with('success', __('Diet plan updated successfully.'));
    }

    public function destroy(MemberDietPlan $dietPlan): RedirectResponse
    {
        $this->authorizeManage($dietPlan->member);

        $member = $dietPlan->member;
        $name = $dietPlan->plan_name;
        $dietPlan->delete();

        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => 'Diet Plan Deleted',
            'description'  => "Deleted diet plan \"{$name}\" for member {$member->name}.",
            'subject_type' => MemberDietPlan::class,
            'subject_id'   => $dietPlan->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        return redirect()->route('members.show', $member)->with('success', __('Diet plan deleted successfully.'));
    }
}

