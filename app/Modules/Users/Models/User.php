<?php

namespace App\Modules\Users\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use App\Models\Tenant;
use App\Models\Tenancy;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Company;
use Bavix\Wallet\Traits\HasWallet;
use Bavix\Wallet\Interfaces\Wallet;

class User extends Authenticatable implements Wallet
{
    use HasFactory, Notifiable, HasWallet, HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'phone2',
        'bio',
        'avatar',
        'country',
        'country_code',
        'lead_source',
        'city',
        'state',
        'postal_code',
        'tax_id',
        'social',
        'first_name',
        'last_name',
        'company_id',
        'status',
        'email_verified_at',
        'verified_by',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',          // staff two-step sign-in (App\Support\TwoFactor): never serialised
        'two_factor_recovery_codes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'email_confirmed_at' => 'datetime', // confirmed with an emailed code (App\Services\EmailOtp)
        'two_factor_confirmed_at' => 'datetime', // staff two-step sign-in turned on (App\Support\TwoFactor)
        'social' => 'array',
        'status' => 'boolean',
    ];

    /**
     * Names are saved clean and in name case whatever the path (sign-up, forms, imports, CRM):
     * "  JOHN   kamau " -> "John Kamau"; a business name keeps its acronyms ("ABC Properties Ltd").
     * Phones and emails are left as they are here (they are login and payment identifiers).
     */
    protected static function booted(): void
    {
        static::saving(function (self $user) {
            foreach (['name', 'first_name', 'last_name'] as $field) {
                if ($user->isDirty($field) && is_string($user->{$field}) && trim($user->{$field}) !== '') {
                    $user->{$field} = \App\Modules\CRM\Support\Normalizer::anyName($user->{$field}) ?? $user->{$field};
                }
            }
            foreach (['city' => 120, 'state' => 120, 'bio' => 2000] as $field => $max) {
                if ($user->isDirty($field) && is_string($user->{$field})) {
                    $user->{$field} = \App\Modules\CRM\Support\Normalizer::text($user->{$field}, $max, $field === 'bio');
                }
            }
        });
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    /** CRM rows (crm_follow_ups pivot) where this person is the contact. */
    public function crmFollowUps()
    {
        return $this->hasMany(\App\Modules\CRM\Models\CrmFollowUp::class, 'user_id');
    }

    /** Countries this person is on the waitlist for (waitlist_entries pivot). */
    public function waitlistEntries()
    {
        return $this->hasMany(\App\Modules\CRM\Models\WaitlistEntry::class);
    }

    public function belongsToCompany(): bool
    {
        return !is_null($this->company_id);
    }

    public function getCompanyNameAttribute(): ?string
    {
        return $this->company ? $this->company->name : null;
    }

    public function getFullNameAttribute(): string
    {
        if ($this->first_name && $this->last_name) {
            return "{$this->first_name} {$this->last_name}";
        }
        return $this->name;
    }

    public function getInitialsAttribute(): string
    {
        $name = $this->full_name;
        $words = explode(' ', $name);
        $initials = '';
        foreach ($words as $word) {
            if (!empty($word)) {
                $initials .= strtoupper($word[0]);
            }
        }
        return substr($initials, 0, 2);
    }

    public function getAvatarUrlAttribute(): string
    {
        if ($this->avatar) {
            return asset('storage/' . $this->avatar);
        }
        
        $name = urlencode($this->full_name);
        return "https://ui-avatars.com/api/?name={$name}&background=0D8F81&color=fff&size=128";
    }

    /**
     * Get social links with proper URLs
     */
    public function getSocialLinksAttribute(): array
    {
        $social = $this->social ?: [];
        
        $links = [];
        
        if (!empty($social['facebook'])) {
            $links['facebook'] = $this->getSocialUrl($social['facebook'], 'https://facebook.com/');
        }
        
        if (!empty($social['twitter'])) {
            $links['twitter'] = $this->getSocialUrl($social['twitter'], 'https://twitter.com/');
        }
        
        if (!empty($social['instagram'])) {
            $links['instagram'] = $this->getSocialUrl($social['instagram'], 'https://instagram.com/');
        }
        
        if (!empty($social['linkedin'])) {
            $links['linkedin'] = $this->getSocialUrl($social['linkedin'], 'https://linkedin.com/in/');
        }
        
        if (!empty($social['whatsapp'])) {
            $links['whatsapp'] = $this->getSocialUrl($social['whatsapp'], 'https://wa.me/');
        }
        
        return $links;
    }

    /**
     * Get social usernames from URLs
     */
    public function getSocialUsernamesAttribute(): array
    {
        $social = $this->social ?: [];
        $usernames = [];
        
        foreach ($social as $platform => $value) {
            $usernames[$platform] = $this->extractUsername($value);
        }
        
        return $usernames;
    }

    /**
     * Helper to extract username from URL
     */
    private function extractUsername(string $url): string
    {
        if (empty($url)) {
            return '';
        }
        
        if (!str_contains($url, '.') && !str_contains($url, '/')) {
            return $url;
        }
        
        $patterns = [
            'facebook' => [
                '/^https?:\/\/(www\.)?facebook\.com\//',
                '/^https?:\/\/fb\.com\//'
            ],
            'twitter' => [
                '/^https?:\/\/(www\.)?twitter\.com\//',
                '/^https?:\/\/x\.com\//'
            ],
            'instagram' => [
                '/^https?:\/\/(www\.)?instagram\.com\//'
            ],
            'linkedin' => [
                '/^https?:\/\/(www\.)?linkedin\.com\/in\//'
            ],
            'whatsapp' => [
                '/^https?:\/\/(www\.)?wa\.me\//',
                '/^https?:\/\/(www\.)?whatsapp\.com\//'
            ]
        ];
        
        foreach ($patterns as $platformPatterns) {
            foreach ($platformPatterns as $pattern) {
                if (preg_match($pattern, $url)) {
                    return preg_replace($pattern, '', $url);
                }
            }
        }
        
        return $url;
    }

    /**
     * Get social URL from username or URL
     */
    private function getSocialUrl(?string $value, string $baseUrl): ?string
    {
        if (empty($value)) {
            return null;
        }
        
        if (filter_var($value, FILTER_VALIDATE_URL)) {
            return $value;
        }
        
        return rtrim($baseUrl, '/') . '/' . ltrim($value, '/');
    }

    /**
     * Prepare social data for storage
     */
    public function prepareSocialData(array $data): array
    {
        $social = [];
        
        foreach ($data as $platform => $value) {
            if (empty($value)) {
                continue;
            }
            
            $value = trim($value);
            
            if (filter_var($value, FILTER_VALIDATE_URL)) {
                $social[$platform] = $value;
            } else {
                $social[$platform] = $this->cleanUsername($value);
            }
        }
        
        return $social;
    }

    /**
     * Clean username (remove @ symbol)
     */
    private function cleanUsername(string $username): string
    {
        return ltrim(trim($username), '@');
    }

    // ========== SPATIE ROLE MANAGEMENT (CLEAN VERSION) ==========

    /**
     * Get user's primary role name.
     * Uses Spatie's native API - this is the single source of truth.
     */
    public function getPrimaryRoleAttribute(): ?string
    {
        return $this->getRoleNames()->first();
    }

    /**
     * Get user's role badge for display
     */
    public function getRoleBadgeAttribute(): string
    {
        $roles = $this->getRoleNames();
        
        if ($roles->isEmpty()) {
            return '<span class="badge bg-secondary">No Role</span>';
        }
        
        $roleColors = [
            'sysadmin' => 'danger',
            'admin' => 'danger',
            'property_manager' => 'primary',
            'accountant' => 'success',
            'meter_reader' => 'info',
            'cleaning_staff' => 'warning',
            'maintenance' => 'warning',
            'security' => 'secondary',
            'tenant' => 'dark',
            'guest' => 'light',
        ];
        
        $badges = [];
        foreach ($roles as $roleName) {
            $color = $roleColors[$roleName] ?? 'secondary';
            $badges[] = sprintf(
                '<span class="badge bg-%s">%s</span>',
                $color,
                e($roleName)
            );
        }
        
        return implode(' ', $badges);
    }

    /**
     * Scope for users with specific role
     * Uses Spatie's built-in scope
     */
    public function scopeWithRole($query, string $roleName)
    {
        return $query->role($roleName);
    }

    /**
     * Scope for users with any of the given roles
     * Uses Spatie's built-in scope
     */
    public function scopeWithAnyRole($query, array $roleNames)
    {
        return $query->role($roleNames);
    }

    // ========== APPLICATION ROLE CHECKS ==========

    /**
     * Check if user can access meter reading features
     */
    public function canReadMeters(): bool
    {
        return $this->hasAnyRole(['sysadmin', 'admin', 'property_manager', 'meter_reader']);
    }

    /**
     * Check if user can manage cleaning tasks
     */
    public function canManageCleaning(): bool
    {
        return $this->hasAnyRole(['sysadmin', 'admin', 'property_manager', 'cleaning_staff']);
    }

    /**
     * Check if user can manage maintenance
     */
    public function canManageMaintenance(): bool
    {
        return $this->hasAnyRole(['sysadmin', 'admin', 'property_manager', 'maintenance']);
    }

    /**
     * Check if user can manage finances
     */
    public function canManageFinances(): bool
    {
        return $this->hasAnyRole(['sysadmin', 'admin', 'accountant']);
    }

    /**
     * Check if user can manage properties
     */
    public function canManageProperties(): bool
    {
        return $this->hasAnyRole(['sysadmin', 'admin', 'property_manager']);
    }

    /**
     * Check if user can manage users
     */
    public function canManageUsers(): bool
    {
        return $this->hasAnyRole(['sysadmin', 'admin']);
    }

    /**
     * Check if user can view reports
     */
    public function canViewReports(): bool
    {
        return $this->hasAnyRole(['sysadmin', 'admin', 'property_manager', 'accountant']);
    }

    /**
     * Check if user is a tenant
     */
    public function isTenant(): bool
    {
        return $this->hasRole('tenant');
    }

    /**
     * Check if user is staff
     */
    public function isStaff(): bool
    {
        return $this->hasAnyRole([
            'sysadmin',
            'admin',
            'property_manager',
            'accountant',
            'meter_reader',
            'cleaning_staff',
            'maintenance',
            'security'
        ]);
    }

    /**
     * Check if user is a system administrator
     */
    public function isSysAdmin(): bool
    {
        return $this->hasRole('sysadmin');
    }

    /**
     * Check if user is an administrator
     * FIXED: Use hasRole() for single role
     */
    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    // ========== RELATIONSHIPS ==========

    /**
     * Get tenant record if user is a tenant
     */
    public function tenant()
    {
        return $this->hasOne(Tenant::class);
    }

    /**
     * Get tenancies for this user (if tenant)
     */
    public function tenancies()
    {
        return $this->hasManyThrough(Tenancy::class, Tenant::class, 'user_id', 'tenant_id');
    }

    /**
     * Get active tenancy for this user (if tenant)
     */
    public function activeTenancy()
    {
        return $this->hasOneThrough(Tenancy::class, Tenant::class, 'user_id', 'tenant_id')
            ->where('tenancies.status', 'active');
    }

    /**
     * Get invoices for this user (if tenant)
     */
    public function invoices()
    {
        return $this->hasManyThrough(Invoice::class, Tenancy::class, 'tenant_id', 'tenancy_id');
    }

    /**
     * Get payments for this user (if tenant)
     */
    public function payments()
    {
        return $this->hasManyThrough(Payment::class, Invoice::class, 'tenancy_id', 'invoice_id');
    }

    /**
     * Get current unit for tenant
     */
    public function getCurrentUnitAttribute()
    {
        if (!$this->isTenant() || !$this->tenant) {
            return null;
        }
        
        $activeTenancy = $this->tenant->activeTenancy;
        return $activeTenancy ? $activeTenancy->unit : null;
    }

    /**
     * Get current property for tenant
     */
    public function getCurrentPropertyAttribute()
    {
        $unit = $this->current_unit;
        return $unit ? $unit->property : null;
    }

    // ========== UTILITY METHODS ==========

    /**
     * Get dashboard route based on user's role
     */
    public function getDashboardRoute(): string
    {
        if ($this->isSysAdmin() || $this->isAdmin()) {
            return route('dashboard.admin');
        }
        
        if ($this->hasRole('property_manager')) {
            return route('dashboard.property-manager');
        }
        
        if ($this->hasRole('accountant')) {
            return route('dashboard.accountant');
        }
        
        if ($this->isTenant()) {
            return route('dashboard.tenant');
        }
        
        if ($this->hasRole('meter_reader')) {
            return route('dashboard.meter-reader');
        }
        
        if ($this->hasRole('cleaning_staff')) {
            return route('dashboard.cleaning');
        }
        
        if ($this->hasRole('maintenance')) {
            return route('dashboard.maintenance');
        }
        
        if ($this->hasRole('security')) {
            return route('dashboard.security');
        }
        
        return route('dashboard');
    }

    /**
     * Get dashboard title based on user's role
     */
    public function getDashboardTitleAttribute(): string
    {
        if ($this->isSysAdmin() || $this->isAdmin()) {
            return 'Administrator Dashboard';
        }
        
        if ($this->hasRole('property_manager')) {
            return 'Property Manager Dashboard';
        }
        
        if ($this->hasRole('accountant')) {
            return 'Accountant Dashboard';
        }
        
        if ($this->isTenant()) {
            return 'Tenant Dashboard';
        }
        
        if ($this->hasRole('meter_reader')) {
            return 'Meter Reader Dashboard';
        }
        
        if ($this->hasRole('cleaning_staff')) {
            return 'Cleaning Staff Dashboard';
        }
        
        if ($this->hasRole('maintenance')) {
            return 'Maintenance Dashboard';
        }
        
        if ($this->hasRole('security')) {
            return 'Security Dashboard';
        }
        
        return 'Dashboard';
    }

    /**
     * Get tenant's registered visitors (if user is tenant)
     */
    public function registeredVisitors()
    {
        if (!$this->tenant) {
            return collect();
        }
        return $this->tenant->registeredVisitors();
    }

    /**
     * Get security logs for tenant's unit
     */
    public function securityLogs()
    {
        if (!$this->tenant) {
            return collect();
        }
        return $this->tenant->securityLogs();
    }

    /**
     * Get or create a wallet for the user
     */
    public function getOrCreateWallet(?string $name = null, ?string $slug = null, ?string $description = null)
    {
        // Try to get existing wallet
        $wallet = $this->wallet;
        
        if ($wallet) {
            return $wallet;
        }
        
        // Create a new wallet if none exists
        return $this->createWallet([
            'name' => $name ?? ($this->name . "'s Wallet"),
            'slug' => $slug ?? ('wallet-' . $this->id . '-' . time()),
            'description' => $description ?? ('Main wallet for ' . $this->name),
        ]);
    }

    /**
     * Check if user has a wallet
     */
    public function hasWallet(): bool
    {
        return $this->wallet !== null;
    }

    /**
     * Get wallet balance (convenience method)
     */
    public function getWalletBalance(): float
    {
        return (float) $this->balance;
    }

    /**
     * Get formatted wallet balance
     */
    public function getFormattedWalletBalance(): string
    {
        return 'KES ' . number_format($this->getWalletBalance(), 2);
    }

    /** Every address this user's mail goes to: their login email plus any work copy (config/crm.php). */
    public function mailboxes(): array
    {
        $email = strtolower(trim((string) $this->email));
        $all = array_merge([$email], (array) (config('crm.work_copies')[$email] ?? []));

        return array_values(array_unique(array_filter($all, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    }
}
