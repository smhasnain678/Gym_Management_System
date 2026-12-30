<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ExpenseController extends Controller
{
    private function resolveMonth(mixed $rawMonth): array
    {
        $month = (is_string($rawMonth) && preg_match('/^(?!0000)\d{4}-(0[1-9]|1[0-2])\z/', $rawMonth) === 1)
            ? $rawMonth
            : now()->format('Y-m');

        return [
            'month' => $month,
            'date'  => Carbon::createFromFormat('!Y-m', $month),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Index — Dashboard and list of expenses
    // ─────────────────────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        ['month' => $month, 'date' => $date] = $this->resolveMonth($request->input('month'));
        $monthLabel = $date->format('F Y');

        $expensesQuery = Expense::with('expenseCategory')
            ->whereMonth('expenses.expense_date', $date->month)
            ->whereYear('expenses.expense_date', $date->year);

        // Search by title or paid_to
        if ($request->filled('search')) {
            $search = $request->search;
            $expensesQuery->where(function ($q) use ($search) {
                $q->where('expenses.title', 'like', "%{$search}%")
                  ->orWhere('expenses.paid_to', 'like', "%{$search}%");
            });
        }

        // Category filter
        if ($request->filled('category') && $request->category !== 'all') {
            $expensesQuery->where('expenses.expense_category_id', $request->category);
        }

        $totalMonthlyExpenses = (clone $expensesQuery)->sum('amount');
        $expenseCount = (clone $expensesQuery)->count();

        // Get category breakdown matching the active month, search, and category filters
        $categoryBreakdown = (clone $expensesQuery)
            ->setEagerLoads([])
            ->join('expense_categories', 'expenses.expense_category_id', '=', 'expense_categories.id')
            ->selectRaw('expense_categories.name, SUM(expenses.amount) as total')
            ->groupBy('expense_categories.name')
            ->orderByDesc('total')
            ->get();

        // Get expenses for the table
        $expenses = $expensesQuery->orderByDesc('expenses.expense_date')->orderByDesc('expenses.id')->paginate(15)->withQueryString();

        $categories = ExpenseCategory::withCount('expenses')->orderBy('name')->get();

        return view('expenses.index', compact(
            'expenses',
            'month',
            'monthLabel',
            'totalMonthlyExpenses',
            'expenseCount',
            'categoryBreakdown',
            'categories'
        ));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Create form
    // ─────────────────────────────────────────────────────────────────────────
    public function create()
    {
        $categories = ExpenseCategory::orderBy('name')->get();
        return view('expenses.create', compact('categories'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Store new expense
    // ─────────────────────────────────────────────────────────────────────────
    public function store(Request $request)
    {
        $validated = $request->validate([
            'expense_category_id' => 'required|exists:expense_categories,id',
            'title'               => 'required|string|max:150',
            'amount'              => 'required|numeric|min:0.01|max:99999999.99',
            'expense_date'        => 'required|date',
            'paid_to'             => 'nullable|string|max:150',
            'receipt_image'       => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:5120',
            'notes'               => 'nullable|string|max:1000',
        ]);

        if ($request->hasFile('receipt_image')) {
            $validated['receipt_image'] = $request->file('receipt_image')->store('receipts', 'public');
        }

        $expense = Expense::create($validated);
        $expense->load('expenseCategory');

        ActivityLog::create([
            'user_id'      => auth()->id(),
            'action'       => 'Expense Added',
            'description'  => 'Expense of ' . number_format($expense->amount, 2) . ' added for ' . $expense->expenseCategory->name . '.',
            'subject_type' => Expense::class,
            'subject_id'   => $expense->id,
            'ip_address'   => request()->ip(),
            'user_agent'   => request()->userAgent(),
        ]);

        return redirect()
            ->route('expenses.index')
            ->with('success', __('Expense recorded successfully.'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Edit form
    // ─────────────────────────────────────────────────────────────────────────
    public function edit(Expense $expense)
    {
        $categories = ExpenseCategory::orderBy('name')->get();
        return view('expenses.edit', compact('expense', 'categories'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Update expense
    // ─────────────────────────────────────────────────────────────────────────
    public function update(Request $request, Expense $expense)
    {
        $validated = $request->validate([
            'expense_category_id' => 'required|exists:expense_categories,id',
            'title'               => 'required|string|max:150',
            'amount'              => 'required|numeric|min:0.01|max:99999999.99',
            'expense_date'        => 'required|date',
            'paid_to'             => 'nullable|string|max:150',
            'receipt_image'       => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:5120',
            'remove_receipt'      => 'nullable|boolean',
            'notes'               => 'nullable|string|max:1000',
        ]);

        unset($validated['remove_receipt']);

        $oldReceipt = $expense->receipt_image;
        $newReceipt = null;
        $shouldDeleteOldReceipt = false;

        if ($request->hasFile('receipt_image')) {
            $newReceipt = $request->file('receipt_image')->store('receipts', 'public');
            $validated['receipt_image'] = $newReceipt;
            $shouldDeleteOldReceipt = (bool) $oldReceipt;
        } elseif ($request->boolean('remove_receipt')) {
            $validated['receipt_image'] = null;
            $shouldDeleteOldReceipt = (bool) $oldReceipt;
        }

        try {
            DB::transaction(function () use ($expense, $validated) {
                $expense->update($validated);
                $expense->load('expenseCategory');

                ActivityLog::create([
                    'user_id'      => auth()->id(),
                    'action'       => 'Expense Updated',
                    'description'  => 'Expense for ' . $expense->expenseCategory->name . ' updated to ' . number_format($expense->amount, 2) . '.',
                    'subject_type' => Expense::class,
                    'subject_id'   => $expense->id,
                    'ip_address'   => request()->ip(),
                    'user_agent'   => request()->userAgent(),
                ]);
            });
        } catch (\Throwable $e) {
            if ($newReceipt) {
                Storage::disk('public')->delete($newReceipt);
            }
            throw $e;
        }

        if ($shouldDeleteOldReceipt && $oldReceipt) {
            Storage::disk('public')->delete($oldReceipt);
        }

        return redirect()
            ->route('expenses.index')
            ->with('success', __('Expense updated successfully.'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Delete expense
    // ─────────────────────────────────────────────────────────────────────────
    public function destroy(Expense $expense)
    {
        $receiptToDelete = null;

        DB::transaction(function () use ($expense, &$receiptToDelete) {
            $expense->load('expenseCategory');
            $receiptToDelete = $expense->receipt_image;
            $categoryName = $expense->expenseCategory->name;
            $amount = $expense->amount;
            $expenseId = $expense->id;

            $expense->delete();

            ActivityLog::create([
                'user_id'      => auth()->id(),
                'action'       => 'Expense Deleted',
                'description'  => 'Expense of ' . number_format($amount, 2) . ' for ' . $categoryName . ' was deleted.',
                'subject_type' => Expense::class,
                'subject_id'   => $expenseId,
                'ip_address'   => request()->ip(),
                'user_agent'   => request()->userAgent(),
            ]);
        });

        if ($receiptToDelete) {
            Storage::disk('public')->delete($receiptToDelete);
        }

        return redirect()
            ->route('expenses.index')
            ->with('success', __('Expense deleted successfully.'));
    }
}
