<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'email_verified_at',
        'tenant_id',
        'role',
        'permissions',
        'is_super_admin',
        'phone',
        'national_id',
        'address',
        'city',
        'bio',
        'emergency_contact_name',
        'emergency_contact_phone',
        'avatar',
        'status',
        'theme_preference',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'avatar_url',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'initial_setup_completed_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'permissions' => 'array',
            'theme_preference' => 'array',
        ];
    }

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * The tenant this user belongs to.
     * Returns null for super-admin users (they have no tenant).
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function clockSessions(): HasMany
    {
        return $this->hasMany(ClockSession::class);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    /**
     * Get the public URL to the user's avatar image.
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if (! $this->avatar) {
            return null;
        }

        if (str_starts_with($this->avatar, 'http://') || str_starts_with($this->avatar, 'https://')) {
            return $this->avatar;
        }

        return Storage::disk('public')->url($this->avatar);
    }

    /**
     * True only for platform-level super admins.
     * Tenant Owners are NOT super admins.
     */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    /**
     * True if this user belongs to a tenant (i.e. is a tenant-side user).
     */
    public function isTenantUser(): bool
    {
        return $this->tenant_id !== null;
    }

    /**
     * Check if this user has a given role within their tenant.
     */
    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    /**
     * Check if the user has permission for a specific module action.
     * Evaluates user custom overrides first, then tenant role settings, then role defaults.
     */
    public function canAccessModule(string $module, string $action = 'view'): bool
    {
        if ($this->is_super_admin || $this->role === 'Owner') {
            return true;
        }

        // 1. User-specific custom overrides
        if (isset($this->permissions[$module][$action])) {
            return (bool) $this->permissions[$module][$action];
        }

        // 2. Tenant-level role overrides
        $tenant = $this->tenant;
        if (isset($tenant?->settings['role_permissions'][$this->role][$module][$action])) {
            return (bool) $tenant->settings['role_permissions'][$this->role][$module][$action];
        }

        // 3. System role defaults
        $defaults = [
            'Administrator' => [
                'pos' => true, 'sales' => true, 'products' => true, 'inventory' => true,
                'purchases' => true, 'customers' => true, 'suppliers' => true, 'expenses' => true,
                'reports' => true, 'users' => true, 'branches' => true, 'settings' => true,
            ],
            'Manager' => [
                'pos' => true, 'sales' => true, 'products' => true, 'inventory' => true,
                'purchases' => true, 'customers' => true, 'suppliers' => true, 'expenses' => true,
                'reports' => true, 'users' => true, 'branches' => true, 'settings' => false,
            ],
            'Cashier' => [
                'pos' => true, 'sales' => true, 'products' => false, 'inventory' => false,
                'purchases' => false, 'customers' => true, 'suppliers' => false, 'expenses' => false,
                'reports' => false, 'users' => false, 'branches' => false, 'settings' => false,
            ],
            'Inventory Manager' => [
                'pos' => false, 'sales' => true, 'products' => true, 'inventory' => true,
                'purchases' => true, 'customers' => false, 'suppliers' => true, 'expenses' => false,
                'reports' => true, 'users' => false, 'branches' => true, 'settings' => false,
            ],
            'Accountant' => [
                'pos' => false, 'sales' => true, 'products' => true, 'inventory' => true,
                'purchases' => true, 'customers' => true, 'suppliers' => true, 'expenses' => true,
                'reports' => true, 'users' => false, 'branches' => true, 'settings' => false,
            ],
            'Supervisor' => [
                'pos' => true, 'sales' => true, 'products' => true, 'inventory' => true,
                'purchases' => false, 'customers' => true, 'suppliers' => false, 'expenses' => true,
                'reports' => true, 'users' => false, 'branches' => false, 'settings' => false,
            ],
        ];

        if ($action === 'view') {
            return (bool) ($defaults[$this->role][$module] ?? false);
        }

        return false;
    }
}
