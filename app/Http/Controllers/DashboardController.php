<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Expense;
use App\Models\FeePayment;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Models\MembershipPlan;
use App\Models\Trainer;
use App\Services\NotificationService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Show the application dashboard with all metrics.
     */
    public function index(NotificationService $notificationService)
    {
        // Sync notifications for Phase 12
        $notificationService->syncDashboardNotifications();

        // 1. Total Members
        $totalMembers = Member::count();

        // 2. Active Members
        $activeMembers = Member::where('status', 'active')->count();

        // 3. Trainers Count
        $activeTrainers = Trainer::where('is_active', true)->count();

        // 4. Today's Attendance
        $todaysAttendance = Attendance::whereDate('date', today())->where('status', 'present')->count();

        // 5. Monthly Revenue (Current Month)
        $monthlyRevenue = FeePayment::whereMonth('payment_date', now()->month)
                                    ->whereYear('payment_date', now()->year)
                                    ->sum('amount_paid');

        // 6. Pending Fees
        $pendingFees = MemberMembership::whereIn('status', ['active', 'expiring_soon'])
                                       ->sum('remaining_amount');

        // 7. Monthly Expenses (Current Month)
        $monthlyExpenses = Expense::whereMonth('expense_date', now()->month)
                                  ->whereYear('expense_date', now()->year)
                                  ->sum('amount');

        // 8. Net Profit
        $netProfit = $monthlyRevenue - $monthlyExpenses;

        // 9. Today's New Members
        $todaysNewMembers = Member::whereDate('joining_date', today())->count();

        // 10. Memberships Expiring Soon (Next 7 Days)
        $expiringMemberships = MemberMembership::with('member')
            ->whereIn('status', ['active', 'expiring_soon'])
            ->whereBetween('end_date', [today(), today()->addDays(7)])
            ->get();

        // 11. Recent Activities (Latest 5)
        $recentActivities = ActivityLog::with('user')
            ->latest()
            ->take(5)
            ->get();

        // 12. Membership Statistics (Active memberships by plan)
        $membershipStats = MembershipPlan::withCount(['memberMemberships' => function ($query) {
            $query->where('status', 'active')
                  ->whereHas('member', function ($q) {
                      $q->whereNull('members.deleted_at');
                  });
        }])->get();

        return view('dashboard', compact(
            'totalMembers',
            'activeMembers',
            'activeTrainers',
            'todaysAttendance',
            'monthlyRevenue',
            'pendingFees',
            'monthlyExpenses',
            'netProfit',
            'todaysNewMembers',
            'expiringMemberships',
            'recentActivities',
            'membershipStats'
        ));
    }

    /**
     * Show the Trainer portal dashboard with assigned member metrics.
     */
    public function trainer()
    {
        $trainer = auth()->user()->trainer;
        $trainerId = $trainer?->id;

        $assignedMembersCount = $trainerId ? Member::where('trainer_id', $trainerId)->count() : 0;
        $assignedActiveCount  = $trainerId ? Member::where('trainer_id', $trainerId)->where('status', 'active')->count() : 0;

        $todaysCheckins = $trainerId
            ? Attendance::whereHas('member', fn ($q) => $q->where('trainer_id', $trainerId))
                ->whereDate('date', today())
                ->where('status', 'present')
                ->count()
            : 0;

        $expiringSoonCount = $trainerId
            ? MemberMembership::whereHas('member', fn ($q) => $q->where('trainer_id', $trainerId))
                ->whereIn('status', ['active', 'expiring_soon'])
                ->whereBetween('end_date', [today(), today()->addDays(7)])
                ->count()
            : 0;

        $assignedMembers = $trainerId
            ? Member::where('trainer_id', $trainerId)
                ->with(['memberships' => fn ($q) => $q->whereIn('status', ['active', 'expiring_soon'])->latest('start_date')])
                ->take(10)
                ->get()
            : collect();

        return view('trainer.dashboard', compact(
            'trainer',
            'assignedMembersCount',
            'assignedActiveCount',
            'todaysCheckins',
            'expiringSoonCount',
            'assignedMembers'
        ));
    }

    /**
     * Show the Receptionist portal dashboard with desk operational metrics.
     * Strictly NO revenue, expense, or net profit figures.
     */
    public function staff()
    {
        $todaysCheckins = Attendance::whereDate('date', today())->where('status', 'present')->count();
        $activeMembers   = Member::where('status', 'active')->count();

        $pendingFeesCount = MemberMembership::whereIn('status', ['active', 'expiring_soon'])
            ->where('remaining_amount', '>', 0)
            ->count();

        $recentMembers = Member::latest()->take(5)->get();
        $recentCheckins = Attendance::with('member')
            ->whereDate('date', today())
            ->where('status', 'present')
            ->latest()
            ->take(8)
            ->get();

        return view('staff.dashboard', compact(
            'todaysCheckins',
            'activeMembers',
            'pendingFeesCount',
            'recentMembers',
            'recentCheckins'
        ));
    }

    /**
     * Show the Member self-service portal dashboard.
     * Read-only, own records only.
     */
    public function member()
    {
        $member = auth()->user()->member;

        if (! $member) {
            $activeMembership = null;
            $daysRemaining = 0;
            $dueBalance = 0;
            $attendances = collect();
            $monthCheckins = 0;
            $payments = collect();
            $activeWorkoutPlan = null;
            $activeDietPlan = null;

            return view('member.dashboard', compact(
                'member',
                'activeMembership',
                'daysRemaining',
                'dueBalance',
                'attendances',
                'monthCheckins',
                'payments',
                'activeWorkoutPlan',
                'activeDietPlan'
            ));
        }

        $activeMembership = $member->memberships()
            ->with('membershipPlan')
            ->whereIn('status', ['active', 'expiring_soon'])
            ->latest('start_date')
            ->first();

        $daysRemaining = 0;
        if ($activeMembership && $activeMembership->end_date) {
            $daysRemaining = max(0, (int) now()->startOfDay()->diffInDays($activeMembership->end_date->copy()->startOfDay(), false));
        }

        $dueBalance = (float) $member->memberships()
            ->whereIn('status', ['active', 'expiring_soon'])
            ->sum('remaining_amount');

        $attendances = $member->attendances()
            ->orderByDesc('date')
            ->take(10)
            ->get();

        $monthCheckins = $member->attendances()
            ->whereMonth('date', now()->month)
            ->whereYear('date', now()->year)
            ->where('status', 'present')
            ->count();

        $payments = $member->feePayments()
            ->with('memberMembership.membershipPlan')
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->take(10)
            ->get();

        $activeWorkoutPlan = $member->workoutPlans()
            ->with('exercises')
            ->where('status', 'active')
            ->latest('start_date')
            ->first();

        $activeDietPlan = $member->dietPlans()
            ->with('meals')
            ->where('status', 'active')
            ->latest('start_date')
            ->first();

        return view('member.dashboard', compact(
            'member',
            'activeMembership',
            'daysRemaining',
            'dueBalance',
            'attendances',
            'monthCheckins',
            'payments',
            'activeWorkoutPlan',
            'activeDietPlan'
        ));
    }
}
