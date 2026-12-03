<?php

namespace App\Observers;

use App\Models\Expense;
use App\Services\CloudSyncService;

class ExpenseObserver
{
    public function created(Expense $expense): void
    {
        if (! $expense->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $expense->tenant_id,
            'expense',
            (string) $expense->id,
            'create',
            [
                'id' => $expense->id,
                'tenant_id' => $expense->tenant_id,
                'user_id' => $expense->user_id,
                'title' => $expense->title,
                'category' => $expense->category,
                'amount' => (float) $expense->amount,
                'date' => $expense->date,
                'payment_method' => $expense->payment_method,
                'branch_id' => $expense->branch_id,
                'description' => $expense->description,
                'created_at' => $expense->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(Expense $expense): void
    {
        if (! $expense->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $expense->tenant_id,
            'expense',
            (string) $expense->id,
            'update',
            [
                'id' => $expense->id,
                'tenant_id' => $expense->tenant_id,
                'title' => $expense->title,
                'category' => $expense->category,
                'amount' => (float) $expense->amount,
                'date' => $expense->date,
                'payment_method' => $expense->payment_method,
                'branch_id' => $expense->branch_id,
                'description' => $expense->description,
            ]
        );
    }

    public function deleted(Expense $expense): void
    {
        if (! $expense->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $expense->tenant_id,
            'expense',
            (string) $expense->id,
            'delete',
            [
                'id' => $expense->id,
                'tenant_id' => $expense->tenant_id,
            ]
        );
    }
}

