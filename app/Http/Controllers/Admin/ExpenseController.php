<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin › Expenses: the business costs (rent, salary, ads…) that the Expense and Profit &
 * Loss reports read, plus the expense types they belong to.
 */
class ExpenseController extends Controller
{
    /** Suggestions for the payment method box (free text, max 40). */
    public const PAYMENT_METHODS = ['Cash', 'Bank transfer', 'bKash', 'Nagad', 'Rocket', 'Card', 'Cheque'];

    public function index(Request $request)
    {
        $filtered = $this->filtered($request);

        $totals = (clone $filtered)->toBase()->reorder()
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total')->first();
        $byCategory = (clone $filtered)->toBase()->reorder()
            ->selectRaw('expense_category_id, SUM(amount) AS total')->groupBy('expense_category_id')
            ->orderByDesc('total')->pluck('total', 'expense_category_id');

        $expenses = $filtered->with(['category:id,name', 'creator:id,name'])
            ->orderByDesc('expense_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $categories = ExpenseCategory::withCount('expenses')->orderBy('sort_order')->orderBy('name')->get();

        $monthTotal = Expense::whereBetween('expense_date', [site_now()->startOfMonth()->toDateString(), site_now()->toDateString()])->sum('amount');

        return view('admin.expenses.index', [
            'expenses' => $expenses,
            'categories' => $categories,
            'totals' => $totals,
            'byCategory' => $byCategory,
            'monthTotal' => (float) $monthTotal,
            'paymentMethods' => self::PAYMENT_METHODS,
        ]);
    }

    public function store(Request $request)
    {
        Expense::create($this->validated($request) + ['created_by' => auth()->id()]);

        return redirect()->route('admin.expenses.index', $request->only('from', 'to', 'category', 'q'))
            ->with('success', 'Expense added.');
    }

    public function edit(Expense $expense)
    {
        return view('admin.expenses.edit', [
            'expense' => $expense,
            'categories' => ExpenseCategory::orderBy('sort_order')->orderBy('name')->get(),
            'paymentMethods' => self::PAYMENT_METHODS,
        ]);
    }

    public function update(Request $request, Expense $expense)
    {
        $expense->update($this->validated($request));

        return redirect()->route('admin.expenses.index')->with('success', 'Expense updated.');
    }

    public function destroy(Expense $expense)
    {
        $expense->delete();

        return redirect()->back(fallback: route('admin.expenses.index'))->with('success', 'Expense deleted.');
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('expense_categories', 'name')],
        ]);
        ExpenseCategory::create([
            'name' => trim($data['name']),
            'sort_order' => (int) ExpenseCategory::max('sort_order') + 1,
            'is_active' => true,
        ]);

        return redirect()->route('admin.expenses.index')->with('success', 'Expense type added.');
    }

    public function destroyCategory(ExpenseCategory $expenseCategory)
    {
        if ($expenseCategory->expenses()->exists()) {
            return redirect()->route('admin.expenses.index')
                ->with('error', "“{$expenseCategory->name}” has expenses, so it can't be deleted. Move or delete those expenses first.");
        }
        $expenseCategory->delete();

        return redirect()->route('admin.expenses.index')->with('success', 'Expense type deleted.');
    }

    /** Expenses matching the page's filters (date range in shop days, type, search). */
    private function filtered(Request $request): Builder
    {
        $q = Expense::query();
        $from = $this->day($request->input('from'));
        $to = $this->day($request->input('to'));
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }
        if ($from) {
            $q->where('expense_date', '>=', $from);
        }
        if ($to) {
            $q->where('expense_date', '<=', $to);
        }
        if ($request->filled('category')) {
            $q->where('expense_category_id', (int) $request->input('category'));
        }
        if ($search = trim((string) $request->input('q'))) {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('reference', 'like', $like)
                ->orWhere('payment_method', 'like', $like)->orWhere('note', 'like', $like));
        }

        return $q;
    }

    private function day(mixed $v): ?string
    {
        if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }

        return checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')],
            'title' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'expense_date' => ['required', 'date'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'expense_category_id' => 'expense type',
            'expense_date' => 'date',
        ]);
        $data['expense_date'] = \Illuminate\Support\Carbon::parse($data['expense_date'])->toDateString();

        return $data;
    }
}
