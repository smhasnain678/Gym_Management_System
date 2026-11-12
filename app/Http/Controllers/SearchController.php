<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\MembershipPlan;

class SearchController extends Controller
{
    /**
     * Search across members, trainers, and membership plans.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        // Global search is forbidden for members
        if ($user && $user->isMember()) {
            abort(403, 'Unauthorized action.');
        }

        $query = $request->get('q', '');
        
        if (empty(trim($query))) {
            return response()->json([
                'members' => [],
                'trainers' => [],
                'plans' => [],
            ]);
        }

        // Search Members (scoped for Trainer)
        $memberQuery = Member::query();
        if ($user && $user->isTrainer()) {
            $memberQuery->where('trainer_id', $user->trainer?->id);
        }
        $memberQuery->where(function ($q) use ($query) {
            $q->where('name', 'like', "%{$query}%")
              ->orWhere('phone', 'like', "%{$query}%")
              ->orWhere('id', 'like', "%{$query}%");
        });
        $members = $memberQuery->select('id', 'name', 'phone', 'status', 'profile_photo')
            ->limit(5)
            ->get();

        // Search Trainers (by name, phone, or specialization)
        $trainers = Trainer::where('name', 'like', "%{$query}%")
            ->orWhere('phone', 'like', "%{$query}%")
            ->orWhere('specialization', 'like', "%{$query}%")
            ->select('id', 'name', 'phone', 'specialization', 'profile_photo')
            ->limit(5)
            ->get();

        // Search Membership Plans (by name)
        $plans = MembershipPlan::where('name', 'like', "%{$query}%")
            ->select('id', 'name', 'price', 'duration_days')
            ->limit(5)
            ->get();

        return response()->json([
            'members' => $members,
            'trainers' => $trainers,
            'plans' => $plans,
        ]);
    }
}
