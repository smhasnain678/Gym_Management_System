<?php

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\FeeController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MembershipPlanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OfflineSyncController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TrainerController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\MemberWorkoutPlanController;
use App\Http\Controllers\MemberDietPlanController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| WarmUp — Web Routes
|--------------------------------------------------------------------------
|
| Role-based access control with action-level permissions and admin invariants.
|
*/

// -------------------------------------------------------------------------
// Root redirect: send guests to login, authenticated users to role dashboard
// -------------------------------------------------------------------------
Route::get('/', function () {
    return auth()->check()
        ? redirect(LoginController::redirectPathForUser(auth()->user()))
        : redirect()->route('login');
});

// -------------------------------------------------------------------------
// Guest-only routes (redirect to role dashboard if already authenticated)
// -------------------------------------------------------------------------
Route::middleware('guest')->group(function () {

    // Login
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);

    // Forgot Password
    Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])
         ->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])
         ->name('password.email');

    // Reset Password
    Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'showResetForm'])
         ->name('password.reset');
    Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])
         ->name('password.update');
});

// -------------------------------------------------------------------------
// Authenticated routes (redirect to login if not authenticated)
// -------------------------------------------------------------------------
Route::middleware('auth')->group(function () {

    // Logout
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Profile (shared across all authenticated roles)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // -------------------------------------------------------------------------
    // Role-specific Portals & Dashboards
    // -------------------------------------------------------------------------
    Route::middleware('role:trainer')->get('/trainer/dashboard', [DashboardController::class, 'trainer'])->name('trainer.dashboard');
    Route::middleware('role:receptionist')->get('/staff/dashboard', [DashboardController::class, 'staff'])->name('staff.dashboard');
    Route::middleware('role:member')->get('/member/dashboard', [DashboardController::class, 'member'])->name('member.dashboard');

    // -------------------------------------------------------------------------
    // Permission-Gated Operational Routes (Members, Attendance, Fees, Search)
    // -------------------------------------------------------------------------

    // Global Search API (Staff with members.view or Admin; blocked for Members)
    Route::get('/api/search', [App\Http\Controllers\SearchController::class, 'index'])->middleware('permission:members.view')->name('api.search');

    // Members Management
    Route::get('members',                       [MemberController::class, 'index'])->middleware('permission:members.view')->name('members.index');
    Route::get('members/create',                [MemberController::class, 'create'])->middleware('permission:members.create')->name('members.create');
    Route::post('members',                      [MemberController::class, 'store'])->middleware('permission:members.create')->name('members.store');
    Route::get('members/{member}',              [MemberController::class, 'show'])->middleware('permission:members.view')->name('members.show');
    Route::get('members/{member}/edit',         [MemberController::class, 'edit'])->middleware('permission:members.edit')->name('members.edit');
    Route::put('members/{member}',              [MemberController::class, 'update'])->middleware('permission:members.edit')->name('members.update');
    Route::patch('members/{member}',            [MemberController::class, 'update'])->middleware('permission:members.edit');
    Route::delete('members/{member}',           [MemberController::class, 'destroy'])->middleware('role:admin')->name('members.destroy');

    Route::post('members/{member}/assign-membership',  [MemberController::class, 'assignMembership'])->middleware('permission:members.edit')->name('members.assign-membership');
    Route::post('members/{member}/renew-membership',   [MemberController::class, 'renewMembership'])->middleware('permission:members.edit')->name('members.renew-membership');
    Route::post('members/{member}/record-payment',     [MemberController::class, 'recordPayment'])->middleware('permission:fees.collect')->name('members.record-payment');
    Route::patch('members/{member}/toggle-status',     [MemberController::class, 'toggleStatus'])->middleware('role:admin')->name('members.toggle-status');
    Route::post('members/{member}/create-login',       [MemberController::class, 'createLogin'])->middleware('role:admin')->name('members.create-login');
    Route::post('members/{member}/reset-password',     [MemberController::class, 'resetPassword'])->middleware('role:admin')->name('members.reset-password');
    Route::post('members/{member}/unlink-login',       [MemberController::class, 'unlinkLogin'])->middleware('role:admin')->name('members.unlink-login');
    Route::post('members/{member}/reactivate-login',   [MemberController::class, 'reactivateLogin'])->middleware('role:admin')->name('members.reactivate-login');

    // Attendance Management
    Route::get('attendances',                          [App\Http\Controllers\AttendanceController::class, 'index'])->middleware('permission:attendance.view')->name('attendances.index');
    Route::post('attendances',                         [App\Http\Controllers\AttendanceController::class, 'store'])->middleware('permission:attendance.add')->name('attendances.store');
    Route::put('attendances/{attendance}',             [App\Http\Controllers\AttendanceController::class, 'update'])->middleware('permission:attendance.add')->name('attendances.update');
    Route::patch('attendances/{attendance}',            [App\Http\Controllers\AttendanceController::class, 'update'])->middleware('permission:attendance.add');
    Route::patch('attendances/{attendance}/checkout',   [App\Http\Controllers\AttendanceController::class, 'checkout'])->middleware('permission:attendance.add')->name('attendances.checkout');

    // Fee Management
    Route::get('/fees',                      [FeeController::class, 'index'])->middleware('permission:fees.view')->name('fees.index');
    Route::get('/fees/history',              [FeeController::class, 'history'])->middleware('permission:fees.view')->name('fees.history');
    Route::post('/fees/pay',                 [FeeController::class, 'pay'])->middleware('permission:fees.collect')->name('fees.pay');
    Route::get('/fees/receipt/{payment}',    [FeeController::class, 'receipt'])->name('fees.receipt');

    // Offline Sync API (Admin full sync; Receptionist with fees.collect for fee_payment_create only)
    Route::post('/api/offline/sync', [OfflineSyncController::class, 'sync'])
        ->middleware(['role:admin,receptionist', 'permission:fees.collect'])
        ->name('api.offline.sync');

    // Workout Plans (Admin & Trainers with workouts.manage; Members read-only own)
    Route::get('workout-plans',                                [MemberWorkoutPlanController::class, 'index'])->name('workout-plans.index');
    Route::get('members/{member}/workout-plans/create',        [MemberWorkoutPlanController::class, 'create'])->name('members.workout-plans.create');
    Route::post('members/{member}/workout-plans',              [MemberWorkoutPlanController::class, 'store'])->name('members.workout-plans.store');
    Route::get('workout-plans/{workoutPlan}',                  [MemberWorkoutPlanController::class, 'show'])->name('workout-plans.show');
    Route::get('workout-plans/{workoutPlan}/edit',             [MemberWorkoutPlanController::class, 'edit'])->name('workout-plans.edit');
    Route::put('workout-plans/{workoutPlan}',                  [MemberWorkoutPlanController::class, 'update'])->name('workout-plans.update');
    Route::delete('workout-plans/{workoutPlan}',               [MemberWorkoutPlanController::class, 'destroy'])->name('workout-plans.destroy');

    // Diet & Nutrition Plans (Admin & Trainers with diets.manage; Members read-only own)
    Route::get('diet-plans',                                   [MemberDietPlanController::class, 'index'])->name('diet-plans.index');
    Route::get('members/{member}/diet-plans/create',           [MemberDietPlanController::class, 'create'])->name('members.diet-plans.create');
    Route::post('members/{member}/diet-plans',                 [MemberDietPlanController::class, 'store'])->name('members.diet-plans.store');
    Route::get('diet-plans/{dietPlan}',                        [MemberDietPlanController::class, 'show'])->name('diet-plans.show');
    Route::get('diet-plans/{dietPlan}/edit',                   [MemberDietPlanController::class, 'edit'])->name('diet-plans.edit');
    Route::put('diet-plans/{dietPlan}',                        [MemberDietPlanController::class, 'update'])->name('diet-plans.update');
    Route::delete('diet-plans/{dietPlan}',                     [MemberDietPlanController::class, 'destroy'])->name('diet-plans.destroy');

    // -------------------------------------------------------------------------
    // Admin-Only Routes (Role: admin) — Deny-by-Default
    // -------------------------------------------------------------------------
    Route::middleware('role:admin')->group(function () {

        // Admin Dashboard
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // User & Staff Management Console (Admin Only)
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::patch('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');

        // Membership Plans
        Route::resource('membership-plans', MembershipPlanController::class);
        Route::patch('membership-plans/{membershipPlan}/toggle-status', [MembershipPlanController::class, 'toggleStatus'])
             ->name('membership-plans.toggle-status');

        // Trainers Management
        Route::resource('trainers', TrainerController::class);
        Route::patch('trainers/{trainer}/toggle-status', [TrainerController::class, 'toggleStatus'])->name('trainers.toggle-status');

        // Notifications (Admin / Gym Owner Only)
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
        Route::post('/notifications/{notification}/mark-read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');
        Route::get('/api/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('api.notifications.unread-count');

        // Activity Logs
        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');

        // Settings & Branding
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');

        // Backup & Restore
        Route::get('/settings/backup/download', [SettingsController::class, 'downloadBackup'])->name('settings.backup.download');
        Route::post('/settings/backup/restore', [SettingsController::class, 'restoreBackup'])->name('settings.backup.restore');

        // Reports
        Route::get('/reports', [App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/revenue', [App\Http\Controllers\ReportController::class, 'revenue'])->name('reports.revenue');
        Route::get('/reports/attendance', [App\Http\Controllers\ReportController::class, 'attendance'])->name('reports.attendance');
        Route::get('/reports/members', [App\Http\Controllers\ReportController::class, 'members'])->name('reports.members');
        Route::get('/reports/members/{member}/print', [App\Http\Controllers\ReportController::class, 'printMember'])->name('reports.members.print');
        Route::get('/reports/memberships', [App\Http\Controllers\ReportController::class, 'memberships'])->name('reports.memberships');
        Route::get('/reports/trainers', [App\Http\Controllers\ReportController::class, 'trainers'])->name('reports.trainers');
        Route::get('/reports/fees', [App\Http\Controllers\ReportController::class, 'fees'])->name('reports.fees');
        Route::get('/reports/expenses', [App\Http\Controllers\ReportController::class, 'expenses'])->name('reports.expenses');

        // Expense Management
        Route::resource('expenses', ExpenseController::class)->except(['show']);
        Route::post('expense-categories', [ExpenseCategoryController::class, 'store'])->name('expense-categories.store');
        Route::match(['put', 'patch'], 'expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'update'])->name('expense-categories.update');
        Route::delete('expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'destroy'])->name('expense-categories.destroy');
    });
});
