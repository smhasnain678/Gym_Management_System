<?php

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('warmup:create-owner', function (): int {
    $askValidated = function (string $prompt, string $field, array $rules, bool $secret = false, ?callable $transform = null): ?string {
        $raw = $secret ? $this->secret($prompt) : $this->ask($prompt);
        $value = $transform ? $transform((string) $raw) : (string) $raw;

        $validator = Validator::make([$field => $value], [$field => $rules]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return null;
        }

        return $value;
    };

    $name = $askValidated(
        'Owner name',
        'name',
        ['required', 'string', 'max:100'],
        transform: static fn (string $v): string => trim($v),
    );
    if ($name === null) {
        return Command::FAILURE;
    }

    // Enforce lowercase uniqueness across both MySQL (case-insensitive) and SQLite test runs.
    $uniqueLowerEmail = static function (string $attribute, mixed $value, Closure $fail): void {
        if (User::whereRaw('LOWER(email) = ?', [strtolower((string) $value)])->exists()) {
            $fail('The email has already been taken.');
        }
    };

    $email = $askValidated(
        'Owner email',
        'email',
        ['required', 'string', 'email', 'max:150', 'unique:users,email', $uniqueLowerEmail],
        transform: static fn (string $v): string => strtolower(trim($v)),
    );
    if ($email === null) {
        return Command::FAILURE;
    }

    $password = $askValidated(
        'Password (min 8 characters)',
        'password',
        ['required', 'string', 'min:8'],
        secret: true,
    );
    if ($password === null) {
        return Command::FAILURE;
    }

    $confirmation = (string) $this->secret('Confirm password');
    if (! hash_equals($password, $confirmation)) {
        $this->error('The password confirmation does not match.');

        return Command::FAILURE;
    }

    $user = User::create([
        'name'              => $name,
        'email'             => $email,
        'role'              => 'admin',
        'password'          => Hash::make($password),
        'is_active'         => true,
        'email_verified_at' => now(),
    ]);

    $this->info("Owner account created for {$user->email} (role: {$user->role}).");

    return Command::SUCCESS;
})->purpose('Create an initial Gym Owner (admin) account interactively');
