<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * Display a listing of staff and admin accounts.
     * Members are strictly managed in the Members module.
     */
    public function index(Request $request): View
    {
        $query = User::whereIn('role', ['admin', 'trainer', 'receptionist'])
            ->with(['trainer', 'permissions']);

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('name')->paginate(15)->withQueryString();

        $stats = [
            'total'        => User::whereIn('role', ['admin', 'trainer', 'receptionist'])->count(),
            'trainers'     => User::where('role', 'trainer')->count(),
            'receptionist' => User::where('role', 'receptionist')->count(),
            'active'       => User::whereIn('role', ['admin', 'trainer', 'receptionist'])->where('is_active', true)->count(),
        ];

        return view('users.index', compact('users', 'stats'));
    }

    /**
     * Show the form for creating a new Trainer or Receptionist account.
     */
    public function create(): View
    {
        $unlinkedTrainers = Trainer::whereNull('user_id')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $ceilings = config('permissions.ceilings', []);
        $groupedPermissions = $this->buildGroupedPermissions($ceilings);

        return view('users.create', compact('unlinkedTrainers', 'ceilings', 'groupedPermissions'));
    }

    /**
     * Store a newly created Trainer or Receptionist account.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'                  => ['required', 'string', 'max:255'],
            'email'                 => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password'              => ['required', 'string', 'min:8', 'confirmed'],
            'role'                  => ['required', 'string', Rule::in(['trainer', 'receptionist'])],
            'trainer_id'            => ['nullable'],
            'permissions'           => ['nullable', 'array'],
            'permissions.*'         => ['string', 'max:50'],
        ]);

        // Trainer linkage validation
        if ($validated['role'] === 'trainer') {
            if (empty($request->trainer_id)) {
                throw ValidationException::withMessages([
                    'trainer_id' => [__('Selecting an unlinked Trainer record is mandatory for Trainer accounts.')],
                ]);
            }

            $trainer = Trainer::where('id', $request->trainer_id)->whereNull('user_id')->first();
            if (! $trainer) {
                throw ValidationException::withMessages([
                    'trainer_id' => [__('The selected trainer record is already linked or does not exist.')],
                ]);
            }
        }

        // Role ceiling & admin invariants validation
        $permissions = $this->validatePermissionsForRole(
            $request->input('permissions', []),
            $validated['role']
        );

        $user = User::create([
            'name'      => $validated['name'],
            'email'     => $validated['email'],
            'password'  => Hash::make($validated['password']),
            'role'      => $validated['role'],
            'is_active' => true,
        ]);

        // Link trainer if role is trainer
        if ($validated['role'] === 'trainer') {
            Trainer::where('id', $request->trainer_id)->update(['user_id' => $user->id]);
        }

        // Sync permissions
        $user->syncPermissions($permissions);

        // Activity Log
        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => 'User Created',
            'description'  => "Created {$user->role} user account for {$user->name} ({$user->email}).",
            'subject_type' => User::class,
            'subject_id'   => $user->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        return redirect()->route('users.index')
            ->with('success', __('User account created successfully.'));
    }

    /**
     * Show the form for editing a staff account.
     */
    public function edit(User $user): View|RedirectResponse
    {
        if ($user->role === 'member') {
            abort(404, 'Member accounts are managed in the Members module.');
        }

        $availableTrainers = Trainer::where(function ($q) use ($user) {
            $q->whereNull('user_id')->orWhere('user_id', $user->id);
        })->where('is_active', true)->orderBy('name')->get();

        $ceilings = config('permissions.ceilings', []);
        $groupedPermissions = $this->buildGroupedPermissions($ceilings);
        $userPermissions = $user->permissions()->pluck('permission')->toArray();

        return view('users.edit', compact('user', 'availableTrainers', 'ceilings', 'groupedPermissions', 'userPermissions'));
    }

    /**
     * Update an existing staff user.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        if ($user->role === 'member') {
            abort(404);
        }

        // Prevent self-demotion or self-role-change by current Admin
        if ($user->id === auth()->id() && $request->input('role') !== 'admin') {
            return back()->with('error', __('You cannot change or demote your own administrative role.'));
        }

        $isSelf = $user->id === auth()->id();

        $validated = $request->validate([
            'name'          => ['required', 'string', 'max:255'],
            'email'         => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password'      => ['nullable', 'string', 'min:8', 'confirmed'],
            'role'          => $isSelf ? ['required', 'string', 'in:admin'] : ['required', 'string', Rule::in(['trainer', 'receptionist'])],
            'trainer_id'    => ['nullable'],
            'permissions'   => ['nullable', 'array'],
            'permissions.*' => ['string', 'max:50'],
        ]);

        $targetRole = $isSelf ? 'admin' : $validated['role'];

        // Trainer linkage validation if role is trainer
        if ($targetRole === 'trainer') {
            if (empty($request->trainer_id)) {
                throw ValidationException::withMessages([
                    'trainer_id' => [__('Selecting an unlinked Trainer record is mandatory for Trainer accounts.')],
                ]);
            }

            $trainer = Trainer::where('id', $request->trainer_id)
                ->where(function ($q) use ($user) {
                    $q->whereNull('user_id')->orWhere('user_id', $user->id);
                })->first();

            if (! $trainer) {
                throw ValidationException::withMessages([
                    'trainer_id' => [__('The selected trainer record is already linked to another account.')],
                ]);
            }
        }

        // Validate permissions against target role ceiling (admins bypass ceilings)
        $permissions = [];
        if ($targetRole !== 'admin') {
            $permissions = $this->validatePermissionsForRole(
                $request->input('permissions', []),
                $targetRole
            );
        }

        $roleChanged = $user->role !== $targetRole;

        // Manage trainer unlinking / linking
        if ($user->role === 'trainer' && $targetRole !== 'trainer') {
            Trainer::where('user_id', $user->id)->update(['user_id' => null]);
        } elseif ($targetRole === 'trainer') {
            Trainer::where('user_id', $user->id)
                ->where('id', '!=', $request->trainer_id)
                ->update(['user_id' => null]);

            Trainer::where('id', $request->trainer_id)->update(['user_id' => $user->id]);
        }

        $user->name  = $validated['name'];
        $user->email = $validated['email'];
        if (! $isSelf) {
            $user->role = $targetRole;
        }

        if ($request->filled('password')) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        // Sync permissions (if role changed, resets to new role's permissions)
        if (! $isSelf) {
            $user->syncPermissions($permissions);
        }

        // Activity Log
        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => 'User Updated',
            'description'  => "Updated user account for {$user->name}.",
            'subject_type' => User::class,
            'subject_id'   => $user->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        return redirect()->route('users.index')
            ->with('success', __('User account updated successfully.'));
    }

    /**
     * Toggle active status of a user (deactivate / activate).
     */
    public function toggleStatus(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', __('You cannot deactivate your own account.'));
        }

        if ($user->role === 'member') {
            abort(404);
        }

        $user->is_active = ! $user->is_active;
        $user->save();

        $action = $user->is_active ? 'User Activated' : 'User Deactivated';
        $desc = ($user->is_active ? 'Activated' : 'Deactivated') . " user account for {$user->name}.";

        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => $action,
            'description'  => $desc,
            'subject_type' => User::class,
            'subject_id'   => $user->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        return redirect()->route('users.index')
            ->with('success', __($desc));
    }

    /**
     * Validate permissions against role ceiling and admin invariants.
     */
    protected function validatePermissionsForRole(array $permissions, string $role): array
    {
        $ceiling = config("permissions.ceilings.{$role}", []);
        $adminInvariants = config('permissions.admin_invariants', []);

        $valid = [];

        foreach ($permissions as $perm) {
            // Admin invariants rejection
            foreach ($adminInvariants as $pattern) {
                if (Str::is($pattern, $perm)) {
                    throw ValidationException::withMessages([
                        'permissions' => [__("Permission ':perm' is an administrative invariant and cannot be assigned.", ['perm' => $perm])],
                    ]);
                }
            }

            // Role ceiling guard
            if (! in_array($perm, $ceiling, true)) {
                throw ValidationException::withMessages([
                    'permissions' => [__("Permission ':perm' exceeds the ceiling for role ':role'.", ['perm' => $perm, 'role' => $role])],
                ]);
            }

            $valid[] = $perm;
        }

        return array_values(array_unique($valid));
    }

    /**
     * Group permissions by module from configuration ceilings.
     */
    protected function buildGroupedPermissions(array $ceilings): array
    {
        $allPermissions = [];
        foreach ($ceilings as $role => $perms) {
            foreach ($perms as $perm) {
                $allPermissions[$perm] = true;
            }
        }

        $grouped = [];
        foreach (array_keys($allPermissions) as $perm) {
            $parts = explode('.', $perm, 2);
            $module = $parts[0];
            $action = $parts[1] ?? $perm;

            $grouped[$module][] = [
                'permission' => $perm,
                'action'     => $action,
                'label'      => ucwords(str_replace('_', ' ', $action)),
            ];
        }

        return $grouped;
    }
}
