<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RequiresPlatformAdminAuthentication;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PlatformAdmin extends Command
{
    use RequiresPlatformAdminAuthentication;

    protected $signature = 'platform:admin
                            {action? : Operation to run (see platform:admin --help)}
                            {target? : Tenant ID/slug or account email}
                            {--user= : Tenant user ID for user operations}';

    protected $description = 'Manage tenants and platform accounts from the terminal';

    private const TENANT_FIELDS = [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255'],
        'phone' => ['nullable', 'string', 'max:30'],
        'kra_pin' => ['nullable', 'string', 'max:30'],
        'address' => ['nullable', 'string', 'max:500'],
        'country' => ['required', 'string', 'max:100'],
        'currency' => ['required', 'string', 'max:5'],
        'business_type' => ['required', 'string', 'max:100'],
        'plan' => ['required', 'in:Basic,Pro,Enterprise'],
        'billing_cycle' => ['required', 'in:Weekly,Monthly,Quarterly,Semi-Annual,Annual'],
        'status' => ['required', 'in:Trial,Active,Suspended,Expired'],
        'branch_count' => ['required', 'integer', 'min:1'],
        'user_count' => ['required', 'integer', 'min:1'],
        'storage_quota_mb' => ['required', 'integer', 'min:1'],
        'monthly_revenue' => ['required', 'numeric', 'min:0'],
        'next_billing_date' => ['nullable', 'date'],
    ];

    private const USER_ROLES = [
        'Owner',
        'Administrator',
        'Manager',
        'Supervisor',
        'Cashier',
        'Inventory Manager',
        'Accountant',
    ];

    public function handle(): int
    {
        $action = $this->argument('action');
        $isInitialAdminSetup = $action === 'platform-user:create'
            && ! User::where('is_super_admin', true)->exists();

        if (! $this->authenticatePlatformAdmin($isInitialAdminSetup)) {
            return self::FAILURE;
        }

        return $action ? $this->runAction($action) : $this->runMenu();
    }

    private function runMenu(): int
    {
        $actions = [
            'dashboard' => 'Platform overview',
            'tenants' => 'List tenants',
            'create' => 'Create tenant (show tenant:create usage)',
            'show' => 'Tenant details',
            'edit' => 'Edit tenant profile',
            'suspend' => 'Suspend tenant',
            'activate' => 'Activate tenant',
            'delete' => 'Delete tenant and its data',
            'modules' => 'Manage tenant modules',
            'billing' => 'Manage subscription and billing',
            'payments' => 'Manage tenant payment methods',
            'policies' => 'Manage device and network policies',
            'users' => 'List tenant users',
            'user:create' => 'Create tenant user',
            'user:update' => 'Update tenant user',
            'user:password' => 'Reset tenant user password',
            'user:delete' => 'Delete tenant user',
            'platform-users' => 'List platform administrator accounts',
            'platform-user:create' => 'Create platform administrator account',
            'platform-user:password' => 'Reset platform administrator password',
            'platform-user:status' => 'Update platform administrator status',
            'exit' => 'Exit',
        ];

        while (true) {
            $selected = $this->choice('Choose a platform administration task', array_values($actions));
            $action = array_search($selected, $actions, true);

            if ($action === 'exit') {
                return self::SUCCESS;
            }

            $result = $this->runAction($action);
            if ($result !== self::SUCCESS) {
                return $result;
            }
            $this->newLine();
        }
    }

    private function runAction(string|false $action): int
    {
        return match ($action) {
            'dashboard' => $this->dashboard(),
            'tenants' => $this->listTenants(),
            'create' => $this->showTenantCreateUsage(),
            'show' => $this->showTenant(),
            'edit' => $this->editTenant(),
            'suspend' => $this->setTenantStatus('Suspended'),
            'activate' => $this->setTenantStatus('Active'),
            'delete' => $this->deleteTenant(),
            'modules' => $this->editModules(),
            'billing' => $this->editBilling(),
            'payments' => $this->editPayments(),
            'policies' => $this->editPolicies(),
            'users' => $this->listTenantUsers(),
            'user:create' => $this->createTenantUser(),
            'user:update' => $this->updateTenantUser(),
            'user:password' => $this->resetTenantUserPassword(),
            'user:delete' => $this->deleteTenantUser(),
            'platform-users' => $this->listPlatformUsers(),
            'platform-user:create' => $this->createPlatformUser(),
            'platform-user:password' => $this->resetPlatformUserPassword(),
            'platform-user:status' => $this->updatePlatformUserStatus(),
            default => $this->invalidAction(),
        };
    }

    private function dashboard(): int
    {
        $this->table(
            ['Metric', 'Count'],
            [
                ['Tenants', Tenant::count()],
                ['Active tenants', Tenant::where('status', 'Active')->count()],
                ['Suspended tenants', Tenant::where('status', 'Suspended')->count()],
                ['Demo tenants', Tenant::where('is_demo', true)->count()],
                ['Tenant users', User::whereNotNull('tenant_id')->count()],
                ['Platform administrators', User::where('is_super_admin', true)->count()],
            ]
        );

        return self::SUCCESS;
    }

    private function listTenants(): int
    {
        $tenants = Tenant::orderBy('name')->get();
        foreach ($tenants as $tenant) {
            $this->line("Name: {$tenant->name}");
            $this->line('URL: '.$tenant->getSubdomainUrl());
            $this->line("Business type: {$tenant->business_type}");
            $this->line("Email: {$tenant->email}");
            $this->line('Date created: '.($tenant->created_at?->format('Y-m-d') ?? 'Unknown'));
            $this->line("Subscription: {$tenant->plan} ({$tenant->billing_cycle})");
            $this->line("Branches: {$tenant->branch_count}");
            $this->line("Status: {$tenant->status}");
            $this->newLine();
        }

        return self::SUCCESS;
    }

    private function showTenantCreateUsage(): int
    {
        $this->line('Create tenants using the existing provisioning command:');
        $this->info('php artisan tenant:create "Business name" --email=owner@example.com');
        $this->line('Run php artisan tenant:create --help for all payment, plan, and branch options.');

        return self::SUCCESS;
    }

    private function showTenant(): int
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $this->table(
            ['Field', 'Value'],
            [
                ['Name', $tenant->name],
                ['URL', $tenant->getSubdomainUrl()],
                ['Business type', $tenant->business_type],
                ['Email', $tenant->email],
                ['Date created', $tenant->created_at?->format('Y-m-d') ?? 'Unknown'],
                ['Subscription', "{$tenant->plan} ({$tenant->billing_cycle})"],
                ['Branches', $tenant->branch_count],
                ['Status', $tenant->status],
            ]
        );

        return self::SUCCESS;
    }

    private function editTenant(): int
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $field = $this->choice('Choose a profile field', array_keys(self::TENANT_FIELDS));
        $value = $this->ask("New {$field} value (leave blank to clear nullable fields)", (string) $tenant->getAttribute($field));
        $value = $value === '' ? null : $value;
        $rules = self::TENANT_FIELDS[$field];
        if ($field === 'email') {
            $rules[] = Rule::unique('tenants', 'email')->ignore($tenant->id);
        }

        $validated = Validator::make([$field => $value], [$field => $rules])->validate();
        $tenant->update($validated);
        $this->info("Updated {$field} for {$tenant->name}.");

        return self::SUCCESS;
    }

    private function setTenantStatus(string $status): int
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $tenant->update(['status' => $status]);
        $this->info("{$tenant->name} is now {$status}.");

        return self::SUCCESS;
    }

    private function deleteTenant(): int
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $this->warn("This permanently deletes {$tenant->name} and all its tenant data.");
        if ($this->ask('Type the tenant slug to confirm') !== $tenant->slug) {
            $this->error('Confirmation did not match; nothing was deleted.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($tenant) {
            $tenant->users()->delete();
            $tenant->delete();
        });
        $this->info('Tenant and associated data deleted.');

        return self::SUCCESS;
    }

    private function editModules(): int
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $modules = $tenant->enabled_modules ?? [];
        $this->line('Currently enabled: '.($modules ? implode(', ', $modules) : '(none)'));
        $module = trim($this->ask('Module identifier to toggle'));
        if ($module === '') {
            $this->error('Module identifier cannot be empty.');

            return self::FAILURE;
        }

        if (in_array($module, $modules, true)) {
            $modules = array_values(array_filter($modules, fn ($item) => $item !== $module));
            $enabled = false;
        } else {
            $modules[] = $module;
            $enabled = true;
        }

        $tenant->update(['enabled_modules' => $modules]);
        $this->info("Module {$module} ".($enabled ? 'enabled' : 'disabled').'.');

        return self::SUCCESS;
    }

    private function editBilling(): int
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $field = $this->choice('Subscription setting', ['plan', 'billing_cycle', 'next_billing_date', 'storage_quota_mb']);
        $value = match ($field) {
            'plan' => $this->choice('Plan', ['Basic', 'Pro', 'Enterprise']),
            'billing_cycle' => $this->choice('Billing cycle', ['Weekly', 'Monthly', 'Quarterly', 'Semi-Annual', 'Annual']),
            'next_billing_date' => $this->ask('Next billing date (YYYY-MM-DD)', $tenant->next_billing_date?->toDateString()),
            default => $this->ask('Storage quota in MB', (string) $tenant->storage_quota_mb),
        };

        $rules = match ($field) {
            'plan' => [Rule::in(['Basic', 'Pro', 'Enterprise'])],
            'billing_cycle' => [Rule::in(['Weekly', 'Monthly', 'Quarterly', 'Semi-Annual', 'Annual'])],
            'next_billing_date' => ['nullable', 'date'],
            default => ['required', 'integer', 'min:1'],
        };

        $validated = Validator::make([$field => $value], [$field => $rules])->validate();
        $tenant->update($validated);
        $this->info("Updated {$field} for {$tenant->name}.");

        return self::SUCCESS;
    }

    private function editPayments(): int
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $settings = $tenant->settings ?? [];
        $methods = $settings['payment_methods'] ?? [];
        if (! $methods) {
            $this->error('No payment methods are configured for this tenant.');

            return self::FAILURE;
        }

        $labels = [];
        foreach ($methods as $index => $method) {
            $labels[$index] = sprintf(
                '%s [%s]',
                $method['name'] ?? $method['id'] ?? "Method {$index}",
                ! empty($method['enabled']) ? 'enabled' : 'disabled'
            );
        }
        $selectedLabel = $this->choice('Payment method', array_values($labels));
        $index = array_search($selectedLabel, $labels, true);
        $operation = $this->choice('Operation', ['Toggle enabled state', 'Edit a detail']);

        if ($operation === 'Toggle enabled state') {
            $methods[$index]['enabled'] = ! (bool) ($methods[$index]['enabled'] ?? false);
        } else {
            $details = $methods[$index]['details'] ?? [];
            if (! $details) {
                $this->error('This payment method has no editable details.');

                return self::FAILURE;
            }

            $key = $this->choice('Detail to edit', array_keys($details));
            if (is_bool($details[$key])) {
                $details[$key] = $this->confirm("Enable {$key}?", $details[$key]);
            } else {
                $details[$key] = $this->ask("New value for {$key}", (string) $details[$key]);
            }
            $methods[$index]['details'] = $details;
        }

        $settings['payment_methods'] = $methods;
        $tenant->update(['settings' => $settings]);
        $this->info('Payment settings saved.');

        return self::SUCCESS;
    }

    private function editPolicies(): int
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $policyName = $this->choice('Policy group', ['device_policy', 'network_policy']);
        $policy = $tenant->{$policyName} ?? [];
        if (! $policy) {
            $this->error('No policy settings exist for this tenant.');

            return self::FAILURE;
        }

        $key = $this->choice('Policy setting', array_keys($policy));
        if (is_bool($policy[$key])) {
            $policy[$key] = $this->confirm("Enable {$key}?", $policy[$key]);
        } elseif ($key === 'selected_device_types') {
            $devices = $this->ask("Comma-separated values for {$key}", implode(',', $policy[$key]));
            $policy[$key] = array_values(array_filter(array_map('trim', explode(',', $devices))));
        } else {
            $policy[$key] = $this->ask("New value for {$key}", (string) ($policy[$key] ?? ''));
        }

        $tenant->update([$policyName => $policy]);
        $this->info('Tenant security policy saved.');

        return self::SUCCESS;
    }

    private function listTenantUsers(): int
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $rows = $tenant->users()->orderBy('id')->get(['id', 'name', 'email', 'role', 'status'])
            ->map(fn (User $user) => [$user->id, $user->name, $user->email, $user->role, $user->status])
            ->all();
        $this->table(['ID', 'Name', 'Email', 'Role', 'Status'], $rows);

        return self::SUCCESS;
    }

    private function createTenantUser(): int
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return self::FAILURE;
        }

        $data = [
            'name' => $this->ask('Name'),
            'email' => $this->ask('Email'),
            'role' => $this->choice('Role', self::USER_ROLES),
            'phone' => $this->ask('Phone (optional)'),
        ];
        $data['password'] = $this->promptForPassword('Temporary password', 8);
        if ($data['password'] === null) {
            return self::FAILURE;
        }

        Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(self::USER_ROLES)],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8'],
        ])->validate();

        $tenant->users()->create([
            ...$data,
            'phone' => $data['phone'] ?: null,
            'status' => 'Active',
            'email_verified_at' => now(),
            'is_super_admin' => false,
        ]);
        $this->info('Tenant user created.');

        return self::SUCCESS;
    }

    private function updateTenantUser(): int
    {
        $user = $this->tenantUser();
        if (! $user) {
            return self::FAILURE;
        }

        $field = $this->choice('User field', ['name', 'role', 'status', 'phone']);
        $value = match ($field) {
            'role' => $this->choice('Role', self::USER_ROLES),
            'status' => $this->choice('Status', ['Active', 'Inactive', 'Suspended']),
            default => $this->ask("New {$field}", (string) $user->{$field}),
        };
        $rules = match ($field) {
            'name' => ['required', 'string', 'max:255'],
            'role' => [Rule::in(self::USER_ROLES)],
            'status' => [Rule::in(['Active', 'Inactive', 'Suspended'])],
            default => ['nullable', 'string', 'max:30'],
        };
        Validator::make([$field => $value], [$field => $rules])->validate();
        $user->update([$field => $value === '' ? null : $value]);
        $this->info('Tenant user updated.');

        return self::SUCCESS;
    }

    private function resetTenantUserPassword(): int
    {
        $user = $this->tenantUser();
        if (! $user) {
            return self::FAILURE;
        }

        $password = $this->promptForPassword('New password', 8);
        if ($password === null) {
            return self::FAILURE;
        }

        Validator::make(['password' => $password], ['password' => ['required', 'string', 'min:8']])->validate();
        $user->update(['password' => $password]);
        $this->info('Password reset. The password was not displayed or logged.');

        return self::SUCCESS;
    }

    private function deleteTenantUser(): int
    {
        $user = $this->tenantUser();
        if (! $user) {
            return self::FAILURE;
        }

        if ($user->role === 'Owner' && $user->tenant->users()->where('role', 'Owner')->count() <= 1) {
            $this->error('Cannot delete the tenant’s last Owner.');

            return self::FAILURE;
        }

        if (! $this->confirm("Permanently delete {$user->email}?")) {
            return self::SUCCESS;
        }

        $user->delete();
        $this->info('Tenant user deleted.');

        return self::SUCCESS;
    }

    private function listPlatformUsers(): int
    {
        $rows = User::where('is_super_admin', true)->orderBy('id')->get()
            ->map(fn (User $user) => [$user->id, $user->name, $user->email, $user->status, $user->email_verified_at ? 'Yes' : 'No'])
            ->all();
        $this->table(['ID', 'Name', 'Email', 'Status', 'Verified'], $rows);

        return self::SUCCESS;
    }

    private function createPlatformUser(): int
    {
        $data = [
            'name' => $this->ask('Administrator name'),
            'email' => $this->ask('Administrator email'),
        ];
        $data['password'] = $this->promptForPassword('Password', 16, true);
        if ($data['password'] === null) {
            return self::FAILURE;
        }

        Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => $this->platformPasswordRules(),
        ])->validate();

        if (! $this->confirm('Grant this account platform administrator access?')) {
            return self::SUCCESS;
        }

        User::create([
            ...$data,
            'tenant_id' => null,
            'role' => 'Super Admin',
            'is_super_admin' => true,
            'status' => 'Active',
            'email_verified_at' => now(),
        ]);
        $this->info('Platform administrator created. No web admin login is available.');

        return self::SUCCESS;
    }

    private function resetPlatformUserPassword(): int
    {
        $user = $this->platformUser();
        if (! $user) {
            return self::FAILURE;
        }

        $password = $this->promptForPassword('New password', 16, true);
        if ($password === null) {
            return self::FAILURE;
        }

        Validator::make(['password' => $password], ['password' => $this->platformPasswordRules()])->validate();
        $user->update(['password' => $password]);
        $this->info('Platform account password reset. The password was not displayed or logged.');

        return self::SUCCESS;
    }

    private function promptForPassword(string $prompt, int $minimumLength, bool $requireComplexity = false): ?string
    {
        $this->line("Password input is hidden. Type at least {$minimumLength} characters and press Enter; no characters will appear.");
        if ($requireComplexity) {
            $this->line('Platform passwords must include uppercase and lowercase letters, a number, and a symbol.');
        }

        while (true) {
            $password = (string) ($this->secret("{$prompt} (minimum {$minimumLength} characters)") ?? '');
            $validation = Validator::make(
                ['password' => $password],
                ['password' => $requireComplexity
                    ? $this->platformPasswordRules()
                    : ['required', 'string', "min:{$minimumLength}"]]
            );

            if ($validation->fails()) {
                foreach ($validation->errors()->all() as $error) {
                    $this->error($error);
                }

                continue;
            }

            $confirmation = (string) ($this->secret('Enter the same password again to confirm') ?? '');
            if (! hash_equals($password, $confirmation)) {
                $this->error('Passwords did not match. Please try again; no changes have been saved.');

                continue;
            }

            return $password;
        }
    }

    private function platformPasswordRules(): array
    {
        return ['required', 'string', Password::min(16)->mixedCase()->numbers()->symbols()];
    }

    private function updatePlatformUserStatus(): int
    {
        $user = $this->platformUser();
        if (! $user) {
            return self::FAILURE;
        }

        $user->update(['status' => $this->choice('Status', ['Active', 'Inactive', 'Suspended'])]);
        $this->info('Platform account status updated.');

        return self::SUCCESS;
    }

    private function tenant(): ?Tenant
    {
        $target = $this->argument('target') ?: $this->ask('Tenant ID or slug');
        $tenant = Tenant::query()->where(function ($query) use ($target) {
            if (is_numeric($target)) {
                $query->where('id', (int) $target)->orWhere('slug', $target);
            } else {
                $query->where('slug', $target);
            }
        })->first();

        if (! $tenant) {
            $this->error("Tenant [{$target}] was not found.");
        }

        return $tenant;
    }

    private function tenantUser(): ?User
    {
        $tenant = $this->tenant();
        if (! $tenant) {
            return null;
        }

        $userId = $this->option('user') ?: $this->ask('Tenant user ID');
        $user = $tenant->users()->whereKey($userId)->first();
        if (! $user) {
            $this->error("User [{$userId}] does not belong to tenant [{$tenant->slug}].");
        }

        return $user;
    }

    private function platformUser(): ?User
    {
        $email = $this->argument('target') ?: $this->ask('Platform administrator email');
        $user = User::where('is_super_admin', true)->where('email', $email)->first();
        if (! $user) {
            $this->error("Platform administrator [{$email}] was not found.");
        }

        return $user;
    }

    private function invalidAction(): int
    {
        $this->error('Unknown action. Run php artisan platform:admin --help or start the interactive menu.');

        return self::INVALID;
    }
}
