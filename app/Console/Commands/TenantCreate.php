<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RequiresPlatformAdminAuthentication;
use App\Mail\TenantAccountCredentials;
use App\Models\Tenant;
use App\Services\TenantProvisioningService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class TenantCreate extends Command
{
    use RequiresPlatformAdminAuthentication;

    protected $signature = 'tenant:create
                            {name? : Business/store name}
                            {--slug= : URL slug (auto-generated from name if omitted)}
                            {--email= : Contact email address}
                            {--owner-name= : Owner full name}
                            {--owner-email= : Owner login email (defaults to contact email)}
                            {--owner-password= : Owner password (auto-generated if omitted)}
                            {--phone= : Contact phone number}
                            {--address= : Business address}
                            {--kra-pin= : KRA PIN (optional)}
                            {--plan= : Subscription plan (Basic, Pro, Enterprise)}
                            {--business-type= : Business type}
                            {--branch-count= : Number of branches}
                            {--currency= : Default currency}
                            {--country= : Default country}
                            {--billing-cycle= : Billing cycle}
                            {--enable-cash : Enable Cash payment}
                            {--enable-mpesa-till : Enable M-Pesa Till}
                            {--enable-mpesa-paybill : Enable M-Pesa Paybill}
                            {--enable-card : Enable Card PDQ}
                            {--enable-bank : Enable Bank/Pesalink}
                            {--enable-credit : Enable Customer Credit}
                            {--mpesa-till-number= : M-Pesa Till number}
                            {--mpesa-paybill-number= : M-Pesa Paybill number}
                            {--mpesa-paybill-account= : M-Pesa Paybill account}
                            {--card-terminal-id= : Card PDQ terminal ID}
                            {--card-bank-name= : Card bank name}
                            {--bank-name= : Bank name for wire transfers}
                            {--bank-account-name= : Bank account name}
                            {--bank-account-number= : Bank account number}';

    protected $description = 'Provision a new real tenant account without using the admin panel';

    public function handle(): int
    {
        if (! $this->authenticatePlatformAdmin()) {
            return self::FAILURE;
        }

        $interactive = $this->input->isInteractive();
        $name = $this->argument('name');

        if (! $name && $interactive) {
            $name = $this->ask('Business/store name');
        }

        if (! $name) {
            return $this->failWithMessage('Business/store name is required. Run interactively or supply the name argument.');
        }

        $email = $this->option('email');
        if (! $email && $interactive) {
            $email = $this->ask('Business contact email');
        }

        if (! $email) {
            return $this->failWithMessage('Business contact email is required. Run interactively or supply --email.');
        }

        $ownerName = $this->option('owner-name');
        if (! $ownerName && $interactive) {
            $ownerName = $this->ask('Owner full name', $name.' Owner');
        }

        $ownerEmail = $this->option('owner-email');
        if (! $ownerEmail && $interactive) {
            $ownerEmail = $this->ask('Owner login email', $email);
        }

        $data = [
            'name' => $name,
            'slug' => $this->option('slug'),
            'email' => $email,
            'owner_name' => $ownerName ?: $name.' Owner',
            'owner_email' => $ownerEmail ?: $email,
            'owner_password' => $this->option('owner-password') ?: Str::password(16),
            'phone' => $this->option('phone') ?? ($interactive ? $this->ask('Business phone (optional)') : null),
            'address' => $this->option('address') ?? ($interactive ? $this->ask('Business address (optional)') : null),
            'kra_pin' => $this->option('kra-pin'),
            'plan' => $this->option('plan') ?: ($interactive ? $this->choice('Subscription plan', ['Basic', 'Pro', 'Enterprise'], 'Pro') : 'Pro'),
            'business_type' => $this->option('business-type') ?: ($interactive ? $this->choice('Business type', $this->businessTypes(), 'Supermarket') : 'Supermarket'),
            'branch_count' => (int) ($this->option('branch-count') !== null
                ? $this->option('branch-count')
                : ($interactive ? $this->ask('Number of branches', '1') : 1)),
            'currency' => $this->option('currency') ?: ($interactive ? $this->choice('Currency', ['KES', 'USD', 'UGX', 'TZS'], 'KES') : 'KES'),
            'country' => $this->option('country') ?: ($interactive ? $this->ask('Country', 'Kenya') : 'Kenya'),
            'billing_cycle' => $this->option('billing-cycle') ?: ($interactive ? $this->choice('Billing cycle', ['Weekly', 'Monthly', 'Quarterly', 'Semi-Annual', 'Annual'], 'Monthly') : 'Monthly'),
            'enable_cash' => true,
            'enable_mpesa_till' => $this->option('enable-mpesa-till'),
            'enable_mpesa_paybill' => $this->option('enable-mpesa-paybill'),
            'enable_card' => $this->option('enable-card'),
            'enable_bank' => $this->option('enable-bank'),
            'enable_credit' => $this->option('enable-credit'),
            'mpesa_till_number' => $this->option('mpesa-till-number'),
            'mpesa_paybill_number' => $this->option('mpesa-paybill-number'),
            'mpesa_paybill_account' => $this->option('mpesa-paybill-account'),
            'card_terminal_id' => $this->option('card-terminal-id'),
            'card_bank_name' => $this->option('card-bank-name'),
            'bank_name' => $this->option('bank-name'),
            'bank_account_name' => $this->option('bank-account-name'),
            'bank_account_number' => $this->option('bank-account-number'),
        ];

        if ($interactive) {
            $this->configurePayments($data);
            if (! $this->configureModules($data)) {
                return self::FAILURE;
            }
        }

        if (! $this->validateInputs($data)) {
            return self::FAILURE;
        }

        if ($interactive && ! $this->confirmProvisioning($data)) {
            $this->warn('Tenant creation cancelled. No database changes were made.');

            return self::FAILURE;
        }

        $service = new TenantProvisioningService;
        $result = $service->provision($data);
        $tenant = $result['tenant'];
        $loginUrl = url('/login?tenant='.urlencode($tenant->slug));
        $emailSent = false;

        try {
            Mail::to($result['credentials']['owner_email'])->send(new TenantAccountCredentials(
                businessName: $tenant->name,
                ownerName: $data['owner_name'],
                loginEmail: $result['credentials']['owner_email'],
                password: $result['credentials']['owner_password'],
                loginUrl: $loginUrl,
            ));
            $emailSent = true;
            $this->info('Login details emailed to '.$result['credentials']['owner_email'].'.');
        } catch (Throwable $exception) {
            $this->error('Tenant was created, but the credentials email could not be sent: '.$exception->getMessage());
            $this->warn('Use the login link and credentials printed below to provide access securely.');
        }

        $this->info('');
        $this->info('Tenant provisioned successfully');
        $this->info('===========================');
        $this->line('Tenant ID:   '.$result['credentials']['tenant_id']);
        $this->line('Name:        '.$result['credentials']['tenant_name']);
        $this->line('Slug:        '.$result['credentials']['subdomain']);
        $this->line('Login URL:   '.$loginUrl);
        $this->line('Owner Email: '.$result['credentials']['owner_email']);
        $this->line('Owner Pass:  '.$result['credentials']['owner_password']);
        $this->line('Owner Name:  '.$data['owner_name']);
        $this->info('');
        $this->warn('Save the owner password above — it cannot be recovered.');
        $this->info('');

        if ($this->option('slug') === null) {
            $existing = Tenant::where('slug', 'like', Str::slug($name).'%')->count();
            if ($existing > 1) {
                $this->warn('Note: Multiple tenants share this base name. Slug was auto-suffixed to ensure uniqueness.');
            }
        }

        return $emailSent ? self::SUCCESS : self::FAILURE;
    }

    protected function configurePayments(array &$data): void
    {
        $this->info('Choose payment methods. Cash is enabled by default; optional methods can be configured later in tenant settings.');
        $data['enable_cash'] = $this->confirm('Enable Cash?', true);
        $data['enable_mpesa_till'] = $this->confirm('Enable M-Pesa Till?', (bool) $this->option('enable-mpesa-till'));
        if ($data['enable_mpesa_till']) {
            $data['mpesa_till_number'] = $this->askDigits('M-Pesa Till number', $this->option('mpesa-till-number'));
        }

        $data['enable_mpesa_paybill'] = $this->confirm('Enable M-Pesa Paybill?', (bool) $this->option('enable-mpesa-paybill'));
        if ($data['enable_mpesa_paybill']) {
            $data['mpesa_paybill_number'] = $this->askDigits('M-Pesa Paybill business number', $this->option('mpesa-paybill-number'));
            $data['mpesa_paybill_account'] = $this->askPaymentDetail('M-Pesa Paybill account number (optional)', $this->option('mpesa-paybill-account'), true);
        }

        $data['enable_card'] = $this->confirm('Enable Card / PDQ?', (bool) $this->option('enable-card'));
        if ($data['enable_card']) {
            $data['card_terminal_id'] = $this->askPaymentDetail('Card terminal ID', $this->option('card-terminal-id') ?: 'EQ-PDQ-8901');
            $data['card_bank_name'] = $this->askPaymentDetail('Card bank name', $this->option('card-bank-name') ?: 'Equity Bank');
        }

        $data['enable_bank'] = $this->confirm('Enable Bank / Pesalink?', (bool) $this->option('enable-bank'));
        if ($data['enable_bank']) {
            $data['bank_name'] = $this->askPaymentDetail('Bank name', $this->option('bank-name') ?: 'KCB Bank');
            $data['bank_account_name'] = $this->askPaymentDetail('Bank account name', $this->option('bank-account-name') ?: $data['name']);
            $data['bank_account_number'] = $this->askPaymentDetail('Bank account number', $this->option('bank-account-number'));
        }

        $data['enable_credit'] = $this->confirm('Enable Customer Credit?', (bool) $this->option('enable-credit'));
    }

    protected function configureModules(array &$data): bool
    {
        $provisioner = new TenantProvisioningService;
        $defaults = $provisioner->resolveModules($data['business_type'], $data['plan'], (int) $data['branch_count']);
        $this->line('Default modules for this business: '.implode(', ', $defaults));
        if (! $this->confirm('Customize the enabled modules?', false)) {
            return true;
        }

        $available = $this->availableModules($provisioner);
        $modules = $this->ask('Enter enabled module names separated by commas', implode(', ', $defaults));
        $selected = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $modules)))));
        $invalid = array_values(array_diff($selected, $available));
        if ($invalid) {
            $this->error('Unknown module(s): '.implode(', ', $invalid).'. Available: '.implode(', ', $available));

            return false;
        }

        if (! $selected) {
            $this->error('At least one module must be enabled.');

            return false;
        }

        $data['enabled_modules'] = $selected;

        return true;
    }

    protected function confirmProvisioning(array $data): bool
    {
        $provisioner = new TenantProvisioningService;
        $modules = $data['enabled_modules']
            ?? $provisioner->resolveModules($data['business_type'], $data['plan'], (int) $data['branch_count']);
        $payments = collect($provisioner->resolvePaymentMethods($data, $data['name']))
            ->map(function (array $method): string {
                $description = ($method['enabled'] ? 'enabled' : 'disabled').': '.$method['name'];
                $details = collect($method['details'] ?? [])
                    ->filter(fn ($value) => is_string($value) && trim($value) !== '')
                    ->map(fn ($value, $key) => "{$key}={$value}")
                    ->implode(', ');

                return $details ? "{$description} ({$details})" : $description;
            })
            ->implode('; ');

        $this->newLine();
        $this->info('Review tenant details before saving:');
        $this->table(
            ['Field', 'Value'],
            [
                ['Business', $data['name']],
                ['Tenant contact email', $data['email']],
                ['Owner name', $data['owner_name']],
                ['Owner login email', $data['owner_email']],
                ['Phone', $data['phone'] ?: '(not provided)'],
                ['Address', $data['address'] ?: '(not provided)'],
                ['Business type', $data['business_type']],
                ['Plan', $data['plan']],
                ['Branches', $data['branch_count']],
                ['Country / currency', $data['country'].' / '.$data['currency']],
                ['Modules', implode(', ', $modules)],
                ['Payment methods', $payments],
            ]
        );

        return $this->confirm('Create this tenant and email the Owner login details?', false);
    }

    protected function askDigits(string $prompt, ?string $default = null): string
    {
        while (true) {
            $value = trim((string) $this->ask($prompt.' (digits only)', $default));
            if ($value !== '' && ctype_digit($value)) {
                return $value;
            }

            $this->error('Enter the numeric Till or Paybill number, not a yes/no answer.');
            $default = null;
        }
    }

    protected function askPaymentDetail(string $prompt, ?string $default = null, bool $allowEmpty = false): string
    {
        while (true) {
            $value = trim((string) $this->ask($prompt, $default));
            if (($allowEmpty && $value === '')
                || ($value !== '' && ! in_array(mb_strtolower($value), ['yes', 'y', 'no', 'n'], true))) {
                return $value;
            }

            $this->error('That looks like a yes/no answer. Enter the actual payment detail, or leave it blank if it is optional.');
            $default = null;
        }
    }

    protected function availableModules(TenantProvisioningService $provisioner): array
    {
        $modules = [];
        foreach ($this->businessTypes() as $businessType) {
            foreach (['Basic', 'Pro', 'Enterprise'] as $plan) {
                $modules = [...$modules, ...$provisioner->resolveModules($businessType, $plan, 2)];
            }
        }

        return array_values(array_unique($modules));
    }

    protected function businessTypes(): array
    {
        return ['Supermarket', 'Wholesale', 'Hardware', 'Electronics', 'Clothing & Apparel', 'Clothing', 'Pharmacy', 'Restaurant', 'General Trade', 'Bakery', 'Petrol Station'];
    }

    protected function validateInputs(array $data): bool
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:tenants,email'],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'owner_password' => ['required', 'string', 'min:12'],
            'plan' => ['required', Rule::in(['Basic', 'Pro', 'Enterprise'])],
            'business_type' => ['required', Rule::in($this->businessTypes())],
            'branch_count' => ['required', 'integer', 'min:1'],
            'enabled_modules' => ['nullable', 'array'],
            'enabled_modules.*' => ['string'],
            'mpesa_till_number' => ['nullable', 'regex:/^\d+$/'],
            'mpesa_paybill_number' => ['nullable', 'regex:/^\d+$/'],
            'mpesa_paybill_account' => ['nullable', 'not_in:yes,y,no,n'],
            'card_terminal_id' => ['nullable', 'not_in:yes,y,no,n'],
            'card_bank_name' => ['nullable', 'not_in:yes,y,no,n'],
            'bank_name' => ['nullable', 'not_in:yes,y,no,n'],
            'bank_account_name' => ['nullable', 'not_in:yes,y,no,n'],
            'bank_account_number' => ['nullable', 'not_in:yes,y,no,n'],
        ];

        if (! empty($data['enable_mpesa_till'])) {
            $rules['mpesa_till_number'] = ['required', 'regex:/^\d+$/'];
        }

        if (! empty($data['enable_mpesa_paybill'])) {
            $rules['mpesa_paybill_number'] = ['required', 'regex:/^\d+$/'];
        }

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return false;
        }

        return true;
    }

    protected function failWithMessage(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
