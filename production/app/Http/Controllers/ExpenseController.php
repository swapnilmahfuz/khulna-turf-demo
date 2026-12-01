<?php

namespace App\Http\Controllers;

use App\Services\Finance\ExpenseService;
use App\Support\BusinessClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function index(Request $request, BusinessClock $clock): View
    {
        $date = (string) $request->query('date', $clock->today());
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : $clock->today();

        return view('expenses.index', [
            'date' => $date, 'today' => $clock->today(),
            'categories' => DB::table('expense_categories')->orderBy('name')->get(),
            'expenses' => DB::table('expenses')->join('expense_categories', 'expense_categories.id', '=', 'expenses.category_id')
                ->whereBetween('spent_at', ["{$date} 00:00:00", "{$date} 23:59:59"])->orderBy('expenses.id')
                ->get(['expenses.id', 'spent_at', 'expense_categories.name as category', 'description', 'amount', 'method', 'reference', 'voided_at']),
        ]);
    }

    public function store(Request $request, ExpenseService $expenses): RedirectResponse
    {
        $data = $request->validate(['category_id' => ['required', 'integer'], 'description' => ['required', 'string', 'max:255'], 'amount' => ['required', 'string', 'max:9'], 'method' => ['required', 'string', 'max:20'], 'reference' => ['nullable', 'string', 'max:100'], 'date' => ['nullable', 'date_format:Y-m-d']]);
        $expenses->add($request->user(), $data);

        return back()->with('status', 'Expense saved.');
    }

    public function void(Request $request, ExpenseService $expenses, int $id): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255'], 'pin' => ['nullable', 'string', 'max:12']]);
        $expenses->void($request->user(), $id, $data['reason'], $data['pin'] ?? null);

        return back()->with('status', 'The expense was voided.');
    }
}
