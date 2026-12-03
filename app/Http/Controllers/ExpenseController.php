<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Expense;
use App\Services\CloudSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant, 403);
        $tenantId = $tenant->id;

        $expenses = Expense::where('tenant_id', $tenantId)
            ->with(['branch', 'user'])
            ->latest('date')
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'title' => $e->title,
                'category' => $e->category,
                'amount' => (float) $e->amount,
                'date' => $e->date?->format('Y-m-d'),
                'payment_method' => $e->payment_method,
                'description' => $e->description,
                'branch_id' => $tenant->hasModule('branches') ? $e->branch_id : null,
                'branch' => $tenant->hasModule('branches') ? $e->branch?->name : null,
                'logged_by' => $e->user?->name ?? 'Admin',
            ]);

        $branches = $tenant->hasModule('branches')
            ? Branch::where('tenant_id', $tenantId)->where('status', 'Active')->get(['id', 'name'])
            : [];

        return Inertia::render('expenses/Index', [
            'expenses' => $expenses,
            'branches' => $branches,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        $user = $request->user();
        abort_unless($tenant && $user && $user->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'payment_method' => 'required|string|max:100',
            'branch_id' => $tenant->hasModule('branches')
                ? ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenant->id)]
                : ['nullable', 'prohibited'],
            'description' => 'nullable|string|max:5000',
        ]);

        $expense = Expense::create([
            ...$validated,
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
        ]);

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'expense',
            (string) $expense->id,
            'create',
            [
                'id' => $expense->id,
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'title' => $validated['title'],
                'category' => $validated['category'],
                'amount' => (float) $validated['amount'],
                'date' => $validated['date'],
                'payment_method' => $validated['payment_method'],
                'branch_id' => $validated['branch_id'] ?? null,
                'description' => $validated['description'] ?? null,
                'created_at' => $expense->created_at?->toIso8601String(),
            ]
        );

        return back()->with('success', 'Expense recorded successfully.');
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant, 403);
        abort_unless($expense->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'payment_method' => 'required|string|max:100',
            'branch_id' => $tenant->hasModule('branches')
                ? ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenant->id)]
                : ['nullable', 'prohibited'],
            'description' => 'nullable|string|max:5000',
        ]);

        $expense->update($validated);

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'expense',
            (string) $expense->id,
            'update',
            [
                'id' => $expense->id,
                'tenant_id' => $tenant->id,
                'title' => $validated['title'],
                'category' => $validated['category'],
                'amount' => (float) $validated['amount'],
                'date' => $validated['date'],
                'payment_method' => $validated['payment_method'],
                'branch_id' => $validated['branch_id'] ?? null,
                'description' => $validated['description'] ?? null,
            ]
        );

        return back()->with('success', 'Expense updated successfully.');
    }

    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant, 403);
        abort_unless($expense->tenant_id === $tenant->id, 403);

        $expense->delete();

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'expense',
            (string) $expense->id,
            'delete',
            [
                'id' => $expense->id,
                'tenant_id' => $tenant->id,
            ]
        );

        return back()->with('success', 'Expense deleted.');
    }
}
