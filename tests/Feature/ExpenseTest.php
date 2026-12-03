<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_tenant_expenses_and_record_update_and_delete_an_expense(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['expenses', 'branches'],
        ]);
        $otherTenant = Tenant::factory()->create(['status' => 'Active']);
        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);
        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Outlet',
            'code' => 'MAIN-01',
            'type' => 'Main HQ',
            'location' => 'Test',
            'status' => 'Active',
        ]);
        Expense::create([
            'tenant_id' => $otherTenant->id,
            'title' => 'Private expense',
            'category' => 'Rent',
            'amount' => 100,
            'date' => today(),
        ]);

        $this->actingAs($owner)
            ->get('/expenses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('expenses', 0)
                ->has('branches', 1));

        $this->actingAs($owner)
            ->post('/expenses', [
                'title' => 'Generator fuel',
                'category' => 'Other Overheads',
                'amount' => 2500,
                'date' => today()->toDateString(),
                'payment_method' => 'Cash',
                'branch_id' => $branch->id,
                'description' => 'Fuel for backup generator',
            ])
            ->assertRedirect();

        $expense = Expense::where('tenant_id', $tenant->id)->sole();
        $this->assertSame($branch->id, $expense->branch_id);
        $this->assertSame($owner->id, $expense->user_id);

        $this->actingAs($owner)
            ->patch("/expenses/{$expense->id}", [
                'title' => 'Generator fuel - updated',
                'category' => 'Maintenance',
                'amount' => 2800,
                'date' => today()->toDateString(),
                'payment_method' => 'M-Pesa Till',
                'branch_id' => $branch->id,
                'description' => 'Updated details',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'tenant_id' => $tenant->id,
            'title' => 'Generator fuel - updated',
            'amount' => 2800,
        ]);

        $this->actingAs($owner)
            ->delete("/expenses/{$expense->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
    }

    public function test_expense_branch_must_belong_to_the_current_tenant(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['expenses', 'branches'],
        ]);
        $otherTenant = Tenant::factory()->create(['status' => 'Active']);
        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);
        $foreignBranch = Branch::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Foreign Outlet',
            'code' => 'OTHER-01',
            'type' => 'Main HQ',
            'location' => 'Test',
            'status' => 'Active',
        ]);

        $this->actingAs($owner)
            ->from('/expenses')
            ->post('/expenses', [
                'title' => 'Invalid assignment',
                'category' => 'Rent',
                'amount' => 1000,
                'date' => today()->toDateString(),
                'payment_method' => 'Cash',
                'branch_id' => $foreignBranch->id,
            ])
            ->assertSessionHasErrors('branch_id');

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_branch_data_is_omitted_when_the_branches_module_is_disabled(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['expenses'],
        ]);
        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);
        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Hidden Outlet',
            'code' => 'HIDDEN-01',
            'type' => 'Main HQ',
            'location' => 'Test',
            'status' => 'Active',
        ]);
        $expense = Expense::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'title' => 'Utilities',
            'category' => 'Electricity',
            'amount' => 500,
            'date' => today(),
        ]);

        $this->actingAs($owner)
            ->get('/expenses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('expenses.0.branch', null)
                ->where('expenses.0.branch_id', null)
                ->has('branches', 0));

        $this->actingAs($owner)
            ->patch("/expenses/{$expense->id}", [
                'title' => 'Utilities',
                'category' => 'Electricity',
                'amount' => 500,
                'date' => today()->toDateString(),
                'payment_method' => 'Cash',
                'branch_id' => null,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'branch_id' => null,
        ]);
    }
}
