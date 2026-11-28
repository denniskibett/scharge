<?php
// app/Models/Company.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Modules\Subscriptions\Models\CompanySubscription;
use App\Modules\Subscriptions\Models\CompanyPaymentMethod;

class Company extends Model
{
    protected $table = 'companies';

    /** CRM pipeline stages. Prospects and customers both live in this table (see `lifecycle`). */
    public const CRM_STAGES = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'qualified' => 'Qualified',
        'demo_booked' => 'Demo booked',
        'proposal' => 'Proposal',
        'negotiation' => 'Negotiation',
        'won' => 'Won',
        'lost' => 'Lost',
        'nurture' => 'Nurture',
    ];

    public const OPEN_CRM_STAGES = ['new', 'contacted', 'qualified', 'demo_booked', 'proposal', 'negotiation'];

    protected $fillable = [
        'name', 'kind', 'registration_number', 'tax_id', 'email', 'phone', 'address',
        'location', 'is_active',
        'lifecycle', 'crm_stage', 'tier', 'owner_id', 'country_code', 'domain', 'name_key', 'source', 'crm_profile',
    ];

    protected $casts = [
        'deleted_at' => 'datetime',
        'is_active' => 'boolean',
        'location' => 'array',
        'crm_profile' => 'array',
        'tier' => 'integer',
    ];

    /**
     * Prospects are hidden everywhere except the CRM. Use Company::crm() to include them.
     * The check waits for the `lifecycle` column so the app keeps working before the SQL is applied.
     */
    protected static function booted(): void
    {
        static $hasLifecycle;
        $hasLifecycle ??= rescue(fn () => \Illuminate\Support\Facades\Schema::hasColumn('companies', 'lifecycle'), false, false);

        if ($hasLifecycle) {
            static::addGlobalScope('customers', fn ($query) => $query->where('companies.lifecycle', '!=', 'prospect'));
        }

        // Soft-deleted companies (removed from the CRM, kept on record) are hidden everywhere. The check waits for
        // the column (database/schema/2026_11_27_company_soft_delete.sql). Imports still find them by domain or name
        // (ContactService::findCompany), so a removed company is never added again.
        static $hasDeletedAt;
        $hasDeletedAt ??= rescue(fn () => \Illuminate\Support\Facades\Schema::hasColumn('companies', 'deleted_at'), false, false);
        if ($hasDeletedAt) {
            static::addGlobalScope('not_deleted', fn ($query) => $query->whereNull('companies.deleted_at'));
        }

        // Whatever path saves a company (forms, imports, CRM, scrapers), the contact fields are stored clean:
        // plain text without tags or control characters, names in name case, phones in +254… form, emails lower-case.
        static::saving(function (self $company) {
            $N = \App\Modules\CRM\Support\Normalizer::class;
            if ($company->isDirty('name') && is_string($company->name)) {
                $company->name = $N::companyName($N::text($company->name, 255)) ?? $company->getOriginal('name');
            }
            foreach (['address' => 500, 'location' => 255, 'registration_number' => 100, 'tax_id' => 100] as $field => $max) {
                if ($company->isDirty($field) && is_string($company->{$field})) {
                    $company->{$field} = $N::text($company->{$field}, $max);
                }
            }
            if ($company->isDirty('phone') && is_string($company->phone)) {
                $company->phone = $N::dialable($company->phone) ?? $N::text($company->phone, 40);
            }
            if ($company->isDirty('email') && is_string($company->email)) {
                $company->email = $N::email($company->email) ?? $N::text($company->email, 255);
            }
        });
    }

    /** Every company the CRM works with: prospects plus customers that came through the pipeline. */
    public static function crm()
    {
        return static::withoutGlobalScope('customers')->whereNotNull('companies.crm_stage');
    }

    public function owner()
    {
        return $this->belongsTo(\App\Modules\Users\Models\User::class, 'owner_id');
    }

    /** The CRM pivot: every contact link, call, note, demo and feedback request for this company. */
    public function followUps()
    {
        return $this->hasMany(\App\Modules\CRM\Models\CrmFollowUp::class);
    }

    public function openFollowUps()
    {
        return $this->followUps()->whereIn('status', ['open', 'scheduled'])->whereNotIn('type', \App\Modules\CRM\Models\CrmFollowUp::NOT_TODO)->orderBy('due_at');
    }

    /** People who represent this company: anyone linked through a CRM row. */
    public function contacts()
    {
        return $this->belongsToMany(\App\Modules\Users\Models\User::class, 'crm_follow_ups', 'company_id', 'user_id')->distinct();
    }

    public function getCrmStageLabelAttribute(): ?string
    {
        return $this->crm_stage ? (self::CRM_STAGES[$this->crm_stage] ?? ucfirst($this->crm_stage)) : null;
    }

    /** Sales-sheet details: website, phone_alt, business_type, portfolio, opportunity, target_role, ... */
    public function profile(string $key, $default = null)
    {
        return data_get($this->crm_profile, $key, $default);
    }

    // Users belonging to this company
    public function users()
    {
        return $this->hasMany(\App\Modules\Users\Models\User::class);
    }
    
    // Properties belonging to this company
    public function properties()
    {
        return $this->hasMany(\App\Models\Property::class);
    }
    
    // Units belonging to this company (through properties)
    public function units()
    {
        return $this->hasManyThrough(\App\Models\Unit::class, \App\Models\Property::class);
    }
    
    // Current active subscription
    public function currentSubscription()
    {
        return $this->hasOne(CompanySubscription::class)
                    ->where('status', 'active')
                    ->where(function($q) {
                        $q->whereNull('ends_at')
                          ->orWhere('ends_at', '>', now());
                    })
                    ->latest();
    }
    
    // All subscriptions history
    public function subscriptions()
    {
        return $this->hasMany(CompanySubscription::class);
    }
    
    public function paymentMethods()
    {
        return $this->hasMany(CompanyPaymentMethod::class);
    }
    
    public function defaultPaymentMethod()
    {
        return $this->hasOne(CompanyPaymentMethod::class)->where('is_default', true);
    }
    
    // Get admin users of this company
    public function adminUsers()
    {
        return $this->users()->whereHas('roles', function($q) {
            $q->whereIn('name', ['super_admin', 'admin']);
        });
    }
    
    // Get staff users of this company (non-tenant)
    public function staffUsers()
    {
        return $this->users()->whereHas('roles', function($q) {
            $q->whereNotIn('name', ['tenant']);
        });
    }
    
    // Get tenant users of this company
    public function tenantUsers()
    {
        return $this->users()->whereHas('roles', function($q) {
            $q->where('name', 'tenant');
        });
    }
    
    // Check if company can access feature
    public function canAccess($feature)
    {
        $subscription = $this->currentSubscription;
        if (!$subscription) return false;
        
        $features = $subscription->plan->features_json;
        $limits = [
            'max_properties' => $features['max_properties'] ?? 0,
            'max_users' => $features['max_users'] ?? 0,
            'storage_gb' => $features['storage_gb'] ?? 0,
        ];
        
        return $limits[$feature] ?? false;
    }
    
    // Get user count
    public function getUserCount()
    {
        return $this->users()->count();
    }
    
    // Get available user slots
    public function getAvailableUserSlots()
    {
        $subscription = $this->currentSubscription;
        if (!$subscription) return 0;
        
        $maxUsers = $subscription->plan->features_json['max_users'] ?? 0;
        $currentUsers = $this->getUserCount();
        
        return max(0, $maxUsers - $currentUsers);
    }


    /**
     * Remove from the CRM but keep the record: hidden everywhere, never emailed, and never re-imported.
     * $reachedOut notes that we had contacted them before removing them.
     */
    public function softDelete(string $reason, bool $reachedOut = true, ?int $by = null): void
    {
        $profile = array_merge($this->crm_profile ?? [], array_filter([
            'do_not_email' => true,
            'reached_out' => $reachedOut ?: null,
            'removed' => ['at' => now()->toDateTimeString(), 'by' => $by, 'reason' => $reason],
        ], fn ($v) => $v !== null));
        $this->forceFill(['crm_profile' => $profile, 'deleted_at' => now()])->saveQuietly();
    }

    /**
     * Undo a removal: the company is back in the CRM with all its history. $how says why ("they replied",
     * "demo form", "signed up", "restored by Aggrey"). Their earlier removal is kept in crm_profile.removed_history.
     */
    public function restoreRemoved(string $how, ?int $by = null): void
    {
        if (! $this->deleted_at) {
            return;
        }
        $profile = $this->crm_profile ?? [];
        $history = (array) ($profile['removed_history'] ?? []);
        $history[] = array_merge((array) ($profile['removed'] ?? []), ['restored_at' => now()->toDateTimeString(), 'restored_how' => $how, 'restored_by' => $by]);
        unset($profile['removed'], $profile['do_not_email']);
        $profile['removed_history'] = $history;
        $this->forceFill(['crm_profile' => $profile, 'deleted_at' => null])->saveQuietly();
        app(\App\Modules\CRM\Services\ContactService::class)->log($this, 'note', 'Back in the CRM: '.$how,
            'This company had been removed. It is restored with its full history'.($by ? '' : ' because they got in touch').'.', [], null, $by);
    }

    /** Restore a removed company when they get in touch again (reply, demo form, website form, sign-up). Returns the company. */
    public static function reachedOut(?self $company, string $how): ?self
    {
        $company?->restoreRemoved($how);

        return $company;
    }
}