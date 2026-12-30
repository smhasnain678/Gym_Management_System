<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    protected function owner(): User
    {
        return User::factory()->create(['is_active' => true]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Seed some expense categories for tests
        ExpenseCategory::insert([
            ['name' => 'Rent'],
            ['name' => 'Utilities'],
            ['name' => 'Equipment'],
            ['name' => 'Maintenance'],
            ['name' => 'Salaries'],
            ['name' => 'Miscellaneous']
        ]);
    }

    public function test_guest_cannot_access_expenses(): void
    {
        $this->get('/expenses')->assertRedirect('/login');
        $this->get('/expenses/create')->assertRedirect('/login');
        $this->post('/expenses')->assertRedirect('/login');
    }

    public function test_authenticated_owner_can_access_expenses(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->get('/expenses')->assertStatus(200);
    }

    public function test_expense_index_renders_correctly(): void
    {
        $owner = $this->owner();
        $response = $this->actingAs($owner)->get('/expenses');
        $response->assertStatus(200);
        $response->assertSee('Expenses');
        $response->assertSee('Total Expenses');
        $response->assertSee('Category Breakdown');
    }

    public function test_add_expense_works(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $response = $this->actingAs($owner)->post('/expenses', [
            'title'               => 'November Rent',
            'expense_category_id' => $category->id,
            'amount'              => 5000.50,
            'expense_date'        => now()->format('Y-m-d'),
            'paid_to'             => 'Landlord LLC',
            'notes'               => 'Paid via bank transfer',
        ]);

        $response->assertRedirect('/expenses');
        $this->assertDatabaseHas('expenses', [
            'title'  => 'November Rent',
            'amount' => 5000.50,
        ]);
    }

    public function test_expense_validation_works(): void
    {
        $owner = $this->owner();
        $response = $this->actingAs($owner)->post('/expenses', []);
        $response->assertSessionHasErrors(['title', 'expense_category_id', 'amount', 'expense_date']);
    }

    public function test_zero_or_negative_amount_is_rejected(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $response = $this->actingAs($owner)->post('/expenses', [
            'title'               => 'Invalid Amount',
            'expense_category_id' => $category->id,
            'amount'              => 0,
            'expense_date'        => now()->format('Y-m-d'),
        ]);
        $response->assertSessionHasErrors('amount');

        $response = $this->actingAs($owner)->post('/expenses', [
            'title'               => 'Negative Amount',
            'expense_category_id' => $category->id,
            'amount'              => -50,
            'expense_date'        => now()->format('Y-m-d'),
        ]);
        $response->assertSessionHasErrors('amount');
    }

    public function test_invalid_category_is_rejected(): void
    {
        $owner = $this->owner();
        $response = $this->actingAs($owner)->post('/expenses', [
            'title'               => 'Invalid Category',
            'expense_category_id' => 9999, // Does not exist
            'amount'              => 100,
            'expense_date'        => now()->format('Y-m-d'),
        ]);
        $response->assertSessionHasErrors('expense_category_id');
    }

    public function test_edit_expense_works(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();
        
        $expense = Expense::create([
            'title'               => 'Old Title',
            'expense_category_id' => $category->id,
            'amount'              => 100.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $response = $this->actingAs($owner)->put("/expenses/{$expense->id}", [
            'title'               => 'New Title',
            'expense_category_id' => $category->id,
            'amount'              => 150.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $response->assertRedirect('/expenses');
        $this->assertDatabaseHas('expenses', [
            'id'     => $expense->id,
            'title'  => 'New Title',
            'amount' => 150.00,
        ]);
    }

    public function test_delete_expense_works(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();
        
        $expense = Expense::create([
            'title'               => 'To be deleted',
            'expense_category_id' => $category->id,
            'amount'              => 100.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $response = $this->actingAs($owner)->delete("/expenses/{$expense->id}");
        $response->assertRedirect('/expenses');
        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
    }

    public function test_monthly_expense_calculation_is_correct(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();
        
        // This month
        Expense::create(['title' => 'E1', 'expense_category_id' => $category->id, 'amount' => 100, 'expense_date' => now()->format('Y-m-d')]);
        Expense::create(['title' => 'E2', 'expense_category_id' => $category->id, 'amount' => 250, 'expense_date' => now()->format('Y-m-d')]);
        
        // Last month
        Expense::create(['title' => 'E3', 'expense_category_id' => $category->id, 'amount' => 500, 'expense_date' => now()->startOfMonth()->subDay()->format('Y-m-d')]);

        $response = $this->actingAs($owner)->get('/expenses');
        $response->assertStatus(200);
        // Ensure the sum of this month (350) is visible, not last month's (500)
        $response->assertSee('350.00');
    }

    public function test_expense_history_displays_records(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();
        
        Expense::create([
            'title'               => 'Unique Expense Title ABC',
            'expense_category_id' => $category->id,
            'amount'              => 123.45,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $response = $this->actingAs($owner)->get('/expenses');
        $response->assertSee('Unique Expense Title ABC');
        $response->assertSee('123.45');
    }

    public function test_activity_log_created_on_add(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $this->actingAs($owner)->post('/expenses', [
            'title'               => 'Test Log',
            'expense_category_id' => $category->id,
            'amount'              => 50,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Expense Added',
            'subject_type' => Expense::class,
        ]);
    }

    public function test_activity_log_created_on_update(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();
        
        $expense = Expense::create([
            'title'               => 'Old',
            'expense_category_id' => $category->id,
            'amount'              => 10,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $this->actingAs($owner)->put("/expenses/{$expense->id}", [
            'title'               => 'New',
            'expense_category_id' => $category->id,
            'amount'              => 20,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Expense Updated',
            'subject_type' => Expense::class,
        ]);
    }

    public function test_activity_log_created_on_delete(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();
        
        $expense = Expense::create([
            'title'               => 'Delete Me',
            'expense_category_id' => $category->id,
            'amount'              => 10,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $this->actingAs($owner)->delete("/expenses/{$expense->id}");

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Expense Deleted',
            'subject_type' => Expense::class,
        ]);
    }

    public function test_malformed_month_on_expense_index_falls_back_safely_to_current_month(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        Expense::create([
            'title'               => 'Current Month Expense',
            'expense_category_id' => $category->id,
            'amount'              => 175.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);
        Expense::create([
            'title'               => 'Previous Month Expense',
            'expense_category_id' => $category->id,
            'amount'              => 425.00,
            'expense_date'        => now()->startOfMonth()->subDay()->format('Y-m-d'),
        ]);

        foreach (['invalid', '2026-13', '0000-01', '2026-00'] as $badMonth) {
            $response = $this->actingAs($owner)->get('/expenses?month=' . urlencode($badMonth));
            $response->assertStatus(200);
            $response->assertViewHas('month', now()->format('Y-m'));
            $response->assertSee('Current Month Expense');
            $response->assertDontSee('Previous Month Expense');
            $response->assertSee('175.00');
        }
    }

    public function test_malformed_month_on_expense_report_falls_back_safely_to_current_month(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        Expense::create([
            'title'               => 'Current Report Expense',
            'expense_category_id' => $category->id,
            'amount'              => 210.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);
        Expense::create([
            'title'               => 'Old Report Expense',
            'expense_category_id' => $category->id,
            'amount'              => 990.00,
            'expense_date'        => now()->startOfMonth()->subDay()->format('Y-m-d'),
        ]);

        $response = $this->actingAs($owner)->get(route('reports.expenses', ['month' => 'not-a-month']));
        $response->assertStatus(200);
        $response->assertViewHas('totalExpenses', 210);
        $response->assertViewHas('expenseCount', 1);
        $response->assertSee('Current Report Expense');
        $response->assertDontSee('Old Report Expense');
    }

    public function test_category_store_redirect_normalizes_malformed_month(): void
    {
        $owner = $this->owner();

        $response = $this->actingAs($owner)->post(route('expense-categories.store'), [
            'name'  => 'Internet',
            'month' => 'invalid-month',
        ]);

        $response->assertRedirect(route('expenses.index', ['month' => now()->format('Y-m')]));
        $this->assertDatabaseHas('expense_categories', ['name' => 'Internet']);
    }

    public function test_month_with_trailing_newline_is_rejected_and_falls_back_to_current_month(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        Expense::create([
            'title'               => 'Current Month Newline Check',
            'expense_category_id' => $category->id,
            'amount'              => 150.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);
        Expense::create([
            'title'               => 'June Newline Check',
            'expense_category_id' => $category->id,
            'amount'              => 300.00,
            'expense_date'        => '2026-06-15',
        ]);

        $monthWithNewline = "2026-06\n";

        $indexRequest = \Illuminate\Http\Request::create('/expenses', 'GET', ['month' => $monthWithNewline]);
        $indexResponse = app(\App\Http\Controllers\ExpenseController::class)->index($indexRequest);
        $this->assertSame(now()->format('Y-m'), $indexResponse->getData()['month']);
        $this->assertEquals(150.00, (float) $indexResponse->getData()['totalMonthlyExpenses']);

        $reportRequest = \Illuminate\Http\Request::create('/reports/expenses', 'GET', ['month' => $monthWithNewline]);
        $reportResponse = app(\App\Http\Controllers\ReportController::class)->expenses($reportRequest);
        $this->assertEquals(150.00, (float) $reportResponse->getData()['totalExpenses']);
        $this->assertSame(1, $reportResponse->getData()['expenseCount']);

        $this->actingAs($owner);
        $categoryRequest = \Illuminate\Http\Request::create('/expense-categories', 'POST', [
            'name'  => 'Newline Redirect Category',
            'month' => $monthWithNewline,
        ]);
        $categoryRedirect = app(\App\Http\Controllers\ExpenseCategoryController::class)->store($categoryRequest);
        $this->assertSame(
            route('expenses.index', ['month' => now()->format('Y-m')]),
            $categoryRedirect->getTargetUrl()
        );
    }

    public function test_filter_and_category_breakdown_stay_consistent_and_never_exceed_100_percent(): void
    {
        $owner = $this->owner();
        $rent = ExpenseCategory::where('name', 'Rent')->first();
        $utilities = ExpenseCategory::where('name', 'Utilities')->first();

        Expense::create([
            'title'               => 'Gym Floor Rent',
            'paid_to'             => 'Main Landlord',
            'expense_category_id' => $rent->id,
            'amount'              => 1000.00,
            'expense_date'        => '2026-06-10',
        ]);
        Expense::create([
            'title'               => 'Electric Bill',
            'paid_to'             => 'Power Corp',
            'expense_category_id' => $utilities->id,
            'amount'              => 200.00,
            'expense_date'        => '2026-06-15',
        ]);

        // Filter by category
        $byCategory = $this->actingAs($owner)->get('/expenses?month=2026-06&category=' . $utilities->id);
        $byCategory->assertStatus(200);
        $byCategory->assertViewHas('totalMonthlyExpenses', 200);
        $byCategory->assertViewHas('expenseCount', 1);
        $breakdown = $byCategory->viewData('categoryBreakdown');
        $this->assertCount(1, $breakdown);
        $this->assertEquals('Utilities', $breakdown->first()->name);
        $this->assertEquals(200.00, (float) $breakdown->first()->total);
        $byCategory->assertSee('width: 100%;', false);

        // Filter by search
        $bySearch = $this->actingAs($owner)->get('/expenses?month=2026-06&search=Power');
        $bySearch->assertStatus(200);
        $bySearch->assertViewHas('totalMonthlyExpenses', 200);
        $bySearch->assertViewHas('expenseCount', 1);
        $searchBreakdown = $bySearch->viewData('categoryBreakdown');
        $this->assertCount(1, $searchBreakdown);
        $this->assertEquals('Utilities', $searchBreakdown->first()->name);
        $bySearch->assertSee('Electric Bill');
        $bySearch->assertDontSee('Gym Floor Rent');
    }

    public function test_month_selector_preserves_search_and_category_filters(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $response = $this->actingAs($owner)->get("/expenses?month=2026-06&search=Electric&category={$category->id}");
        $response->assertStatus(200);
        $response->assertSee('<input type="hidden" name="search" value="Electric">', false);
        $response->assertSee('<input type="hidden" name="category" value="' . $category->id . '">', false);
        $response->assertSee('<input type="hidden" name="month" value="2026-06">', false);
    }

    public function test_expense_index_renders_modals_inside_content_and_uses_delete_modal(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $expense = Expense::create([
            'title'               => 'Water <script>alert(1)</script>',
            'expense_category_id' => $category->id,
            'amount'              => 85.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $response = $this->actingAs($owner)->get('/expenses');
        $response->assertStatus(200);
        $html = $response->getContent();

        $doctypePos = strpos($html, '<!DOCTYPE html>');
        $modalPos = strpos($html, 'id="add-category-modal"');
        $deleteModalPos = strpos($html, 'id="delete-modal"');
        $mainPos = strpos($html, '<main');
        $mainEndPos = strrpos($html, '</main>');

        $this->assertNotFalse($doctypePos);
        $this->assertNotFalse($modalPos);
        $this->assertNotFalse($deleteModalPos);
        $this->assertNotFalse($mainPos);
        $this->assertNotFalse($mainEndPos);
        $this->assertGreaterThan($mainPos, $modalPos);
        $this->assertLessThan($mainEndPos, $modalPos);
        $this->assertGreaterThan($mainPos, $deleteModalPos);
        $this->assertLessThan($mainEndPos, $deleteModalPos);

        // No redundant autofocus inside hidden category modal
        $this->assertStringNotContainsString('autofocus', substr($html, $modalPos, 1500));

        // Raw confirm() removed in favor of shared delete modal
        $this->assertStringNotContainsString('onsubmit="return confirm(', $html);
        $this->assertStringContainsString('openDeleteModal(this.dataset.url, this.dataset.title, this.dataset.message)', $html);
        $this->assertStringContainsString(route('expenses.destroy', $expense), $html);
        // Ensure title inside data-message is escaped against script injection
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_receipt_upload_indicator_replace_and_removal_work(): void
    {
        Storage::fake('public');
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $firstFile = UploadedFile::fake()->image('receipt1.png');
        $this->actingAs($owner)->post('/expenses', [
            'title'               => 'Receipted Expense',
            'expense_category_id' => $category->id,
            'amount'              => 120.00,
            'expense_date'        => now()->format('Y-m-d'),
            'receipt_image'       => $firstFile,
        ])->assertRedirect('/expenses');

        $expense = Expense::where('title', 'Receipted Expense')->firstOrFail();
        $this->assertNotNull($expense->receipt_image);
        Storage::disk('public')->assertExists($expense->receipt_image);

        // Index shows a valid receipt link
        $indexResponse = $this->actingAs($owner)->get('/expenses');
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee(Storage::disk('public')->url($expense->receipt_image), false);

        // Replace receipt
        $oldPath = $expense->receipt_image;
        $secondFile = UploadedFile::fake()->image('receipt2.png');
        $this->actingAs($owner)->put("/expenses/{$expense->id}", [
            'title'               => 'Receipted Expense',
            'expense_category_id' => $category->id,
            'amount'              => 125.00,
            'expense_date'        => now()->format('Y-m-d'),
            'receipt_image'       => $secondFile,
        ])->assertRedirect('/expenses');

        $expense->refresh();
        $this->assertNotEquals($oldPath, $expense->receipt_image);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($expense->receipt_image);

        // Update without uploading or removing keeps current receipt
        $keptPath = $expense->receipt_image;
        $this->actingAs($owner)->put("/expenses/{$expense->id}", [
            'title'               => 'Receipted Expense Kept',
            'expense_category_id' => $category->id,
            'amount'              => 130.00,
            'expense_date'        => now()->format('Y-m-d'),
        ])->assertRedirect('/expenses');

        $expense->refresh();
        $this->assertEquals($keptPath, $expense->receipt_image);
        Storage::disk('public')->assertExists($keptPath);

        // Uploading a new receipt takes precedence over remove_receipt=1
        $thirdFile = UploadedFile::fake()->image('receipt3.png');
        $this->actingAs($owner)->put("/expenses/{$expense->id}", [
            'title'               => 'Receipted Expense Replaced Again',
            'expense_category_id' => $category->id,
            'amount'              => 135.00,
            'expense_date'        => now()->format('Y-m-d'),
            'receipt_image'       => $thirdFile,
            'remove_receipt'      => '1',
        ])->assertRedirect('/expenses');

        $expense->refresh();
        Storage::disk('public')->assertMissing($keptPath);
        Storage::disk('public')->assertExists($expense->receipt_image);

        // Remove receipt without replacement
        $toRemovePath = $expense->receipt_image;
        $this->actingAs($owner)->put("/expenses/{$expense->id}", [
            'title'               => 'Receipted Expense Cleared',
            'expense_category_id' => $category->id,
            'amount'              => 135.00,
            'expense_date'        => now()->format('Y-m-d'),
            'remove_receipt'      => '1',
        ])->assertRedirect('/expenses');

        $expense->refresh();
        $this->assertNull($expense->receipt_image);
        Storage::disk('public')->assertMissing($toRemovePath);
    }

    public function test_missing_receipt_file_does_not_render_broken_link(): void
    {
        Storage::fake('public');
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $expense = Expense::create([
            'title'               => 'Missing Receipt Expense',
            'expense_category_id' => $category->id,
            'amount'              => 45.00,
            'expense_date'        => now()->format('Y-m-d'),
            'receipt_image'       => 'receipts/does-not-exist.png',
        ]);

        $indexResponse = $this->actingAs($owner)->get('/expenses');
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Missing');
        $indexResponse->assertDontSee(Storage::disk('public')->url($expense->receipt_image), false);
    }

    public function test_delete_expense_removes_receipt_file_and_logs_activity(): void
    {
        Storage::fake('public');
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $path = UploadedFile::fake()->image('to-delete.png')->store('receipts', 'public');
        $expense = Expense::create([
            'title'               => 'Delete With Receipt',
            'expense_category_id' => $category->id,
            'amount'              => 75.00,
            'expense_date'        => now()->format('Y-m-d'),
            'receipt_image'       => $path,
        ]);

        Storage::disk('public')->assertExists($path);

        $this->actingAs($owner)->delete("/expenses/{$expense->id}")
            ->assertRedirect('/expenses');

        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
        Storage::disk('public')->assertMissing($path);
        $this->assertDatabaseHas('activity_logs', [
            'action'       => 'Expense Deleted',
            'subject_type' => Expense::class,
            'subject_id'   => $expense->id,
        ]);
    }

    public function test_delete_expense_rolls_back_and_keeps_receipt_if_activity_log_fails(): void
    {
        Storage::fake('public');
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $path = UploadedFile::fake()->image('keep-on-fail.png')->store('receipts', 'public');
        $expense = Expense::create([
            'title'               => 'Transactional Delete',
            'expense_category_id' => $category->id,
            'amount'              => 90.00,
            'expense_date'        => now()->format('Y-m-d'),
            'receipt_image'       => $path,
        ]);

        $eventName = 'eloquent.creating: ' . ActivityLog::class;
        \Illuminate\Support\Facades\Event::listen($eventName, function () {
            throw new \RuntimeException('Simulated audit failure');
        });

        try {
            $this->withoutExceptionHandling()
                ->actingAs($owner)
                ->delete("/expenses/{$expense->id}");
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated audit failure', $e->getMessage());
        } finally {
            \Illuminate\Support\Facades\Event::forget($eventName);
        }

        $this->assertDatabaseHas('expenses', ['id' => $expense->id]);
        Storage::disk('public')->assertExists($path);
    }

    public function test_invalid_receipt_types_and_oversized_files_are_rejected(): void
    {
        Storage::fake('public');
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $expense = Expense::create([
            'title'               => 'Existing Expense',
            'expense_category_id' => $category->id,
            'amount'              => 50.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $invalidFiles = [
            UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
            UploadedFile::fake()->create('vector.svg', 10, 'image/svg+xml'),
            UploadedFile::fake()->create('huge.png', 5121, 'image/png'),
        ];

        foreach ($invalidFiles as $file) {
            $this->actingAs($owner)->post('/expenses', [
                'title'               => 'Bad Receipt Store',
                'expense_category_id' => $category->id,
                'amount'              => 50.00,
                'expense_date'        => now()->format('Y-m-d'),
                'receipt_image'       => $file,
            ])->assertSessionHasErrors('receipt_image');

            $this->actingAs($owner)->put("/expenses/{$expense->id}", [
                'title'               => 'Bad Receipt Update',
                'expense_category_id' => $category->id,
                'amount'              => 50.00,
                'expense_date'        => now()->format('Y-m-d'),
                'receipt_image'       => $file,
            ])->assertSessionHasErrors('receipt_image');
        }
    }

    public function test_amount_exceeding_decimal_column_max_is_rejected(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();

        $expense = Expense::create([
            'title'               => 'Amount Check',
            'expense_category_id' => $category->id,
            'amount'              => 100.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $this->actingAs($owner)->post('/expenses', [
            'title'               => 'Too Large',
            'expense_category_id' => $category->id,
            'amount'              => 100000000.00,
            'expense_date'        => now()->format('Y-m-d'),
        ])->assertSessionHasErrors('amount');

        $this->actingAs($owner)->put("/expenses/{$expense->id}", [
            'title'               => 'Too Large Update',
            'expense_category_id' => $category->id,
            'amount'              => 100000000.00,
            'expense_date'        => now()->format('Y-m-d'),
        ])->assertSessionHasErrors('amount');

        $this->actingAs($owner)->post('/expenses', [
            'title'               => 'Exact Max Amount',
            'expense_category_id' => $category->id,
            'amount'              => 99999999.99,
            'expense_date'        => now()->format('Y-m-d'),
        ])->assertRedirect('/expenses');

        $this->assertDatabaseHas('expenses', [
            'title'  => 'Exact Max Amount',
            'amount' => 99999999.99,
        ]);
    }

    public function test_create_expense_offline_banner_uses_text_content_and_non_admins_are_blocked(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::first();
        $expense = Expense::create([
            'title'               => 'Protected Expense',
            'expense_category_id' => $category->id,
            'amount'              => 40.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $createPage = $this->actingAs($owner)->get(route('expenses.create'));
        $createPage->assertStatus(200);
        $createPage->assertSee('messageEl.textContent = message;', false);
        $createPage->assertDontSee("'<span>' + message + '</span>'", false);

        foreach (['trainer', 'receptionist', 'member'] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $this->actingAs($user)->get(route('expenses.create'))->assertStatus(403);
            $this->actingAs($user)->get(route('expenses.edit', $expense))->assertStatus(403);
            $this->actingAs($user)->put(route('expenses.update', $expense), [])->assertStatus(403);
            $this->actingAs($user)->delete(route('expenses.destroy', $expense))->assertStatus(403);
        }

        $this->assertDatabaseHas('expenses', ['id' => $expense->id]);
    }

    public function test_expense_category_create_validation_trimming_and_activity_log(): void
    {
        $owner = $this->owner();

        // Valid create trims surrounding whitespace and preserves valid month redirect
        $createResponse = $this->actingAs($owner)->post(route('expense-categories.store'), [
            'name'  => '  Insurance  ',
            'month' => '2026-06',
        ]);
        $createResponse->assertRedirect(route('expenses.index', ['month' => '2026-06']));
        $createResponse->assertSessionHas('success');

        $category = ExpenseCategory::where('name', 'Insurance')->firstOrFail();
        $this->assertDatabaseHas('activity_logs', [
            'action'       => 'Expense Category Added',
            'subject_type' => ExpenseCategory::class,
            'subject_id'   => $category->id,
        ]);

        // Empty / whitespace-only rejected
        $this->actingAs($owner)->post(route('expense-categories.store'), [
            'name' => '   ',
        ])->assertSessionHasErrors('name');

        // Duplicate rejected (including with surrounding whitespace)
        $this->actingAs($owner)->post(route('expense-categories.store'), [
            'name' => '  Insurance  ',
        ])->assertSessionHasErrors('name');

        // Over 100 characters rejected
        $this->actingAs($owner)->post(route('expense-categories.store'), [
            'name' => str_repeat('A', 101),
        ])->assertSessionHasErrors('name');
    }

    public function test_expense_category_update_rename_self_ignore_duplicate_and_activity_log(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::where('name', 'Equipment')->firstOrFail();
        $existingExpense = Expense::create([
            'title'               => 'Treadmill Motor',
            'expense_category_id' => $category->id,
            'amount'              => 500.00,
            'expense_date'        => '2026-06-12',
        ]);

        // Updating with its own existing name succeeds
        $this->actingAs($owner)->put(route('expense-categories.update', $category), [
            'name'  => '  Equipment  ',
            'month' => '2026-06',
        ])->assertRedirect(route('expenses.index', ['month' => '2026-06']));

        // Renaming to another existing category name fails
        $this->actingAs($owner)->put(route('expense-categories.update', $category), [
            'name' => 'Rent',
        ])->assertSessionHasErrors('name');
        $this->assertSame('Equipment', $category->fresh()->name);

        // Empty / over 100 chars rejected
        $this->actingAs($owner)->put(route('expense-categories.update', $category), [
            'name' => '   ',
        ])->assertSessionHasErrors('name');
        $this->actingAs($owner)->put(route('expense-categories.update', $category), [
            'name' => str_repeat('B', 101),
        ])->assertSessionHasErrors('name');

        // Valid rename updates DB, logs activity, and preserves malformed-month fallback
        $updateResponse = $this->actingAs($owner)->put(route('expense-categories.update', $category), [
            'name'  => '  Gym Equipment  ',
            'month' => 'invalid-month',
        ]);
        $updateResponse->assertRedirect(route('expenses.index', ['month' => now()->format('Y-m')]));
        $updateResponse->assertSessionHas('success');

        $this->assertSame('Gym Equipment', $category->fresh()->name);
        $this->assertSame('Gym Equipment', $existingExpense->fresh()->expenseCategory->name);
        $this->assertDatabaseHas('activity_logs', [
            'action'       => 'Expense Category Updated',
            'subject_type' => ExpenseCategory::class,
            'subject_id'   => $category->id,
        ]);

        // Linked expense reflects renamed category on index
        $this->actingAs($owner)->get('/expenses?month=2026-06')
            ->assertStatus(200)
            ->assertSee('Gym Equipment');
    }

    public function test_expense_category_delete_unused_and_block_assigned_categories(): void
    {
        $owner = $this->owner();
        $unused = ExpenseCategory::create(['name' => 'Marketing']);
        $used = ExpenseCategory::where('name', 'Rent')->firstOrFail();

        Expense::create([
            'title'               => 'June Rent 1',
            'expense_category_id' => $used->id,
            'amount'              => 1000.00,
            'expense_date'        => '2026-06-01',
        ]);
        Expense::create([
            'title'               => 'June Rent 2',
            'expense_category_id' => $used->id,
            'amount'              => 500.00,
            'expense_date'        => '2026-06-15',
        ]);

        // Deleting a category with assigned expenses is blocked with name and count
        $blocked = $this->actingAs($owner)->delete(route('expense-categories.destroy', [
            'expenseCategory' => $used,
            'month'           => '2026-06',
        ]));
        $blocked->assertRedirect(route('expenses.index', ['month' => '2026-06']));
        $blocked->assertSessionHas('error');
        $errorMessage = session('error');
        $this->assertStringContainsString('Rent', $errorMessage);
        $this->assertStringContainsString('2', $errorMessage);
        $this->assertDatabaseHas('expense_categories', ['id' => $used->id]);
        $this->assertDatabaseCount('expenses', 2);
        $this->assertDatabaseMissing('activity_logs', [
            'action'     => 'Expense Category Deleted',
            'subject_id' => $used->id,
        ]);

        // Deleting an unused category succeeds and logs activity
        $deleted = $this->actingAs($owner)->delete(route('expense-categories.destroy', [
            'expenseCategory' => $unused,
            'month'           => '2026-06',
        ]));
        $deleted->assertRedirect(route('expenses.index', ['month' => '2026-06']));
        $deleted->assertSessionHas('success');
        $this->assertDatabaseMissing('expense_categories', ['id' => $unused->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action'       => 'Expense Category Deleted',
            'subject_type' => ExpenseCategory::class,
            'subject_id'   => $unused->id,
        ]);
    }

    public function test_expense_category_delete_rolls_back_if_activity_log_fails(): void
    {
        $owner = $this->owner();
        $category = ExpenseCategory::create(['name' => 'Temporary Category']);

        $eventName = 'eloquent.creating: ' . ActivityLog::class;
        \Illuminate\Support\Facades\Event::listen($eventName, function () {
            throw new \RuntimeException('Simulated category audit failure');
        });

        try {
            $this->withoutExceptionHandling()
                ->actingAs($owner)
                ->delete(route('expense-categories.destroy', $category));
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated category audit failure', $e->getMessage());
        } finally {
            \Illuminate\Support\Facades\Event::forget($eventName);
        }

        $this->assertDatabaseHas('expense_categories', ['id' => $category->id]);
    }

    public function test_manage_categories_modal_shows_zero_expense_categories_and_escapes_names(): void
    {
        $owner = $this->owner();
        $xssCategory = ExpenseCategory::create(['name' => 'Misc <script>alert(1)</script>']);
        $rent = ExpenseCategory::where('name', 'Rent')->firstOrFail();
        Expense::create([
            'title'               => 'Monthly Lease',
            'expense_category_id' => $rent->id,
            'amount'              => 1000.00,
            'expense_date'        => now()->format('Y-m-d'),
        ]);

        $response = $this->actingAs($owner)->get('/expenses');
        $response->assertStatus(200);
        $html = $response->getContent();

        $managePos = strpos($html, 'id="manage-categories-modal"');
        $addPos = strpos($html, 'id="add-category-modal"');
        $editPos = strpos($html, 'id="edit-category-modal"');
        $deletePos = strpos($html, 'id="delete-modal"');
        $mainPos = strpos($html, '<main');
        $mainEndPos = strrpos($html, '</main>');

        $this->assertNotFalse($managePos);
        $this->assertNotFalse($addPos);
        $this->assertNotFalse($editPos);
        $this->assertNotFalse($deletePos);
        $this->assertGreaterThan($mainPos, $managePos);
        $this->assertLessThan($mainEndPos, $managePos);
        $this->assertGreaterThan($managePos, $addPos);
        $this->assertLessThan($mainEndPos, $addPos);
        $this->assertGreaterThan($addPos, $editPos);
        $this->assertLessThan($mainEndPos, $editPos);
        $this->assertGreaterThan($editPos, $deletePos);
        $this->assertLessThan($mainEndPos, $deletePos);

        // Zero-expense category is listed with count and escaped safely
        $this->assertStringContainsString('0 expenses', $html);
        $this->assertStringContainsString('1 expense', $html);
        $this->assertStringContainsString('In use', $html);
        $this->assertStringContainsString(e($xssCategory->name), $html);
        $this->assertStringContainsString(e(e($xssCategory->name)), $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('assigned expense(s). Deletion will be blocked', $html);
    }

    public function test_expense_category_seeder_is_idempotent_with_existing_and_empty_tables(): void
    {
        // setUp() already seeded the six canonical categories
        $this->assertSame(6, ExpenseCategory::count());
        $this->seed(\Database\Seeders\ExpenseCategorySeeder::class);
        $this->seed(\Database\Seeders\ExpenseCategorySeeder::class);
        $this->assertSame(6, ExpenseCategory::count());

        // Also idempotent starting from an empty table
        ExpenseCategory::query()->delete();
        $this->assertSame(0, ExpenseCategory::count());
        $this->seed(\Database\Seeders\ExpenseCategorySeeder::class);
        $this->seed(\Database\Seeders\ExpenseCategorySeeder::class);
        $this->assertSame(6, ExpenseCategory::count());

        foreach (\Database\Seeders\ExpenseCategorySeeder::DEFAULT_CATEGORIES as $name) {
            $this->assertDatabaseHas('expense_categories', ['name' => $name]);
        }
    }
}
