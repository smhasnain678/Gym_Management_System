<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    /**
     * Determine the redirect dashboard route for a given user role.
     */
    public static function redirectPathForUser(User $user): string
    {
        return match ($user->role) {
            'admin'        => route('dashboard'),
            'trainer'      => route('trainer.dashboard'),
            'receptionist' => route('staff.dashboard'),
            'member'       => route('member.dashboard'),
            default        => route('dashboard'),
        };
    }

    /**
     * Show the login form.
     * Redirect already-authenticated users to their role-specific dashboard.
     */
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect(self::redirectPathForUser(Auth::user()));
        }

        return view('auth.login');
    }

    /**
     * Handle a login request across the 3 portal cards: Owner, Staff, Member.
     */
    public function login(Request $request): RedirectResponse
    {
        $portal = $request->input('portal', 'owner');
        if (! in_array($portal, ['owner', 'staff', 'member'], true)) {
            $portal = 'owner';
        }

        if ($portal === 'member') {
            return $this->loginMember($request);
        }

        return $this->loginStaffOrOwner($request, $portal);
    }

    /**
     * Handle Member portal login via unique Member Code + password.
     */
    protected function loginMember(Request $request): RedirectResponse
    {
        $code = strtoupper(trim((string) $request->input('code', '')));
        $throttleKey = 'member-login:' . Str::lower($code) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()
                ->withInput($request->except('password'))
                ->withErrors([
                    'code' => __('Too many login attempts. Please try again in :seconds seconds.', ['seconds' => $seconds]),
                ]);
        }

        $request->validate([
            'code'     => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $member = Member::withTrashed()->where('code', $code)->first();

        if (! $member) {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['code' => __('Invalid credentials for this portal.')]);
        }

        if ($member->trashed()) {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['code' => __('Your account is inactive. Please contact the front desk.')]);
        }

        if ($member->status === 'suspended') {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['code' => __('Your membership is suspended. Please contact the front desk.')]);
        }

        if (empty($member->user_id)) {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['code' => __('Your account is not linked to a login profile. Please contact the front desk.')]);
        }

        $user = User::find($member->user_id);

        if (! $user || ! $user->is_active) {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['code' => __('Your account is inactive. Please contact the front desk.')]);
        }

        // Stored role authoritative check
        if ($user->role !== 'member') {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['code' => __('Invalid credentials for this portal.')]);
        }

        if (! Hash::check($request->password, $user->password)) {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['code' => __('Invalid credentials for this portal.')]);
        }

        RateLimiter::clear($throttleKey);

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);

        return redirect()->intended(self::redirectPathForUser($user));
    }

    /**
     * Handle Owner (Admin) and Staff (Trainer / Receptionist) login via email + password.
     *
     * Role check is performed BEFORE password verification so that a wrong
     * portal choice always returns the generic portal-mismatch error, never
     * revealing whether the credentials themselves were correct.
     */
    protected function loginStaffOrOwner(Request $request, string $portal): RedirectResponse
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        // Determine which roles are permitted for the chosen card.
        $allowedRoles = match ($portal) {
            'owner' => ['admin'],
            'staff' => ['trainer', 'receptionist'],
            default => [],
        };

        // If the user doesn't exist OR their role doesn't match the card, return
        // the generic portal-mismatch error so callers cannot distinguish between
        // "wrong email", "wrong password", and "wrong portal" via the error message.
        if (! $user || ! in_array($user->role, $allowedRoles, true)) {
            return back()
                ->withInput($request->only('email', 'portal'))
                ->withErrors(['email' => __('Invalid credentials for this portal.')]);
        }

        // Role matched the card — now verify the password.
        if (! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withInput($request->only('email', 'portal'))
                ->withErrors(['email' => __('Invalid credentials for this portal.')]);
        }

        if (! $user->is_active) {
            return back()
                ->withInput($request->only('email', 'portal'))
                ->withErrors(['email' => __('Your account has been deactivated. Please contact support.')]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);

        return redirect()->intended(self::redirectPathForUser($user));
    }

    /**
     * Log the authenticated user out.
     * Invalidates the session and regenerates the CSRF token.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('status', __('You have been securely logged out.'));
    }
}
