<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Role Ceilings
    |--------------------------------------------------------------------------
    |
    | Every role has an immutable ceiling defined here. No user-level
    | assignment can grant permissions outside this ceiling.
    |
    */
    'ceilings' => [
        'trainer' => [
            'members.view',       // Always scoped to assigned members in policy/query
            'attendance.view',    // Always scoped to assigned members
            'attendance.add',     // Always scoped to assigned members
            'workouts.manage',    // Always scoped to assigned members
            'diets.manage',       // Always scoped to assigned members
        ],
        'receptionist' => [
            'members.view',
            'members.create',
            'members.edit',
            'attendance.view',
            'attendance.add',
            'fees.view',
            'fees.collect',
        ],
        'member' => [], // Fixed self-service portal permissions; no configurable toggles
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Invariants
    |--------------------------------------------------------------------------
    |
    | Actions that belong strictly to the Gym Owner (Admin). Non-admin
    | accounts can never be granted these permissions under any circumstances.
    |
    */
    'admin_invariants' => [
        'expenses.*',
        'reports.*',
        'settings.*',
        'users.*',
        'backup.*',
        'activity_logs.*',
        'members.delete',
    ],
];

