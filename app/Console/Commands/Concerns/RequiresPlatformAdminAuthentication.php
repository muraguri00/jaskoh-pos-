<?php

namespace App\Console\Commands\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

trait RequiresPlatformAdminAuthentication
{
    private const AUTH_THROTTLE_KEY = 'platform-admin-cli-auth';

    protected function authenticatePlatformAdmin(bool $allowBootstrap = false): bool
    {
        if (! $this->input->isInteractive()) {
            $this->error('Platform administration requires an interactive terminal so credentials can be entered securely.');

            return false;
        }

        if ($allowBootstrap && ! User::where('is_super_admin', true)->exists()) {
            $this->warn('No platform administrator exists. Create the initial administrator to secure future CLI access.');

            return true;
        }

        if (RateLimiter::tooManyAttempts(self::AUTH_THROTTLE_KEY, 5)) {
            $seconds = RateLimiter::availableIn(self::AUTH_THROTTLE_KEY);
            $this->error("Too many failed sign-in attempts. Try again in {$seconds} seconds.");

            return false;
        }

        $email = mb_strtolower(trim((string) $this->ask('Platform administrator email')));
        $password = (string) ($this->secret('Platform administrator password') ?? '');
        $user = User::query()
            ->where('is_super_admin', true)
            ->whereNull('tenant_id')
            ->where('status', 'Active')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            RateLimiter::hit(self::AUTH_THROTTLE_KEY, 900);
            $this->error('Platform administrator credentials are invalid or the account is inactive.');

            return false;
        }

        RateLimiter::clear(self::AUTH_THROTTLE_KEY);

        return true;
    }
}
