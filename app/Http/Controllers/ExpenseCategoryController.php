<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ExpenseCategory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExpenseCategoryController extends Controller
{
    private function normalizeMonth(mixed $rawMonth): string
    {
        return (is_string($rawMonth) && preg_match('/^(?!0000)\d{4}-(0[1-9]|1[0-2])\z/', $rawMonth) === 1)
            ? $rawMonth
            : now()->format('Y-m');
    }

    private function validateCategoryName(Request $request, ?int $ignoreId = null): array
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => trim($request->input('name'))]);
        }

        $uniqueRule = Rule::unique('expense_categories', 'name');
        if ($ignoreId !== null) {
            $uniqueRule->ignore($ignoreId);
        }

        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                $uniqueRule,
            ],
        ], [
            'name.required' => 'Category name is required.',
            'name.unique'   => 'A category with this name already exists.',
            'name.max'      => 'Category name must not exceed 100 characters.',
        ]);
    }

    private function isForeignKeyConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) $e->getCode();
        $message  = $e->getMessage();

        return $sqlState === '23000'
            || $sqlState === '23503'
            || str_contains($message, 'FOREIGN KEY constraint failed')
            || str_contains($message, '1451')
            || str_contains($message, 'Integrity constraint violation');
    }

    /**
     * Store a newly created expense category.
     */
    public function store(Request $request)
    {
        $validated = $this->validateCategoryName($request);

        $category = ExpenseCategory::create([
            'name' => $validated['name'],
        ]);

        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => 'Expense Category Added',
            'description'  => "Added expense category \"{$category->name}\".",
            'subject_type' => ExpenseCategory::class,
            'subject_id'   => $category->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        $month = $this->normalizeMonth($request->input('month'));

        return redirect()
            ->route('expenses.index', ['month' => $month])
            ->with('success', __('Category ":name" added successfully.', ['name' => $category->name]));
    }

    /**
     * Rename an existing expense category.
     */
    public function update(Request $request, ExpenseCategory $expenseCategory)
    {
        $validated = $this->validateCategoryName($request, $expenseCategory->id);
        $oldName = $expenseCategory->name;

        DB::transaction(function () use ($expenseCategory, $validated, $oldName) {
            $expenseCategory->update([
                'name' => $validated['name'],
            ]);

            ActivityLog::create([
                'user_id'      => auth()->id(),
                'action'       => 'Expense Category Updated',
                'description'  => "Updated expense category \"{$oldName}\" to \"{$expenseCategory->name}\".",
                'subject_type' => ExpenseCategory::class,
                'subject_id'   => $expenseCategory->id,
                'ip_address'   => request()->ip(),
                'user_agent'   => request()->userAgent(),
            ]);
        });

        $month = $this->normalizeMonth($request->input('month'));

        return redirect()
            ->route('expenses.index', ['month' => $month])
            ->with('success', __('Category ":name" updated successfully.', ['name' => $expenseCategory->name]));
    }

    /**
     * Delete an expense category only when no expenses are assigned to it.
     */
    public function destroy(Request $request, ExpenseCategory $expenseCategory)
    {
        $month = $this->normalizeMonth($request->input('month'));
        $categoryName = $expenseCategory->name;
        $expenseCount = $expenseCategory->expenses()->count();

        if ($expenseCount > 0) {
            return redirect()
                ->route('expenses.index', ['month' => $month])
                ->with('error', __('Cannot delete ":name" because :count expense(s) are assigned to it.', [
                    'name'  => $categoryName,
                    'count' => $expenseCount,
                ]));
        }

        try {
            DB::transaction(function () use ($expenseCategory, $categoryName) {
                $categoryId = $expenseCategory->id;
                $expenseCategory->delete();

                ActivityLog::create([
                    'user_id'      => auth()->id(),
                    'action'       => 'Expense Category Deleted',
                    'description'  => "Deleted expense category \"{$categoryName}\".",
                    'subject_type' => ExpenseCategory::class,
                    'subject_id'   => $categoryId,
                    'ip_address'   => request()->ip(),
                    'user_agent'   => request()->userAgent(),
                ]);
            });
        } catch (QueryException $e) {
            if ($this->isForeignKeyConstraintViolation($e)) {
                $currentCount = $expenseCategory->expenses()->count();

                return redirect()
                    ->route('expenses.index', ['month' => $month])
                    ->with('error', __('Cannot delete ":name" because :count expense(s) are assigned to it.', [
                        'name'  => $categoryName,
                        'count' => max(1, $currentCount),
                    ]));
            }

            throw $e;
        }

        return redirect()
            ->route('expenses.index', ['month' => $month])
            ->with('success', __('Category ":name" deleted successfully.', ['name' => $categoryName]));
    }
}
