<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use Illuminate\Database\Seeder;

class ExpenseCategorySeeder extends Seeder
{
    public const DEFAULT_CATEGORIES = [
        'Rent',
        'Utilities',
        'Salaries',
        'Equipment',
        'Maintenance',
        'Miscellaneous',
    ];

    /**
     * Seed the default expense categories idempotently.
     */
    public function run(): void
    {
        foreach (self::DEFAULT_CATEGORIES as $name) {
            ExpenseCategory::firstOrCreate(['name' => $name]);
        }
    }
}
