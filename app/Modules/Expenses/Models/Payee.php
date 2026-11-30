<?php

namespace App\Modules\Expenses\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Schema;

/**
 * Who a business pays: suppliers (type 'vendor', shown as "Supplier"), staff (payroll) and utilities.
 * Suppliers mirror Breve's: contact person, KRA PIN, a default expense category, how to pay them and notes
 * (database/schema/2026_11_30_suppliers.sql). Staff also keep ID, NSSF and SHA numbers.
 */
class Payee extends Model
{
    use HasFactory;

    /** type => label. 'vendor' stays the stored value (enum on live), people see "Supplier". */
    public const TYPES = ['vendor' => 'Supplier', 'staff' => 'Staff', 'utility' => 'Utility'];

    /** How a payee is paid => label. */
    public const PAY_METHODS = ['mpesa' => 'M-Pesa number', 'paybill' => 'Paybill', 'till' => 'Till (Buy Goods)', 'bank' => 'Bank account', 'cash' => 'Cash'];

    protected $fillable = [
        'company_id',
        'slug',
        'name',
        'contact_person',
        'type',
        'expense_category_id',
        'phone',
        'email',
        'location',
        'id_number',
        'kra_pin',
        'nssf_number',
        'sha_number',
        'payment_method',
        'mpesa_number',
        'paybill_number',
        'paybill_account',
        'till_number',
        'bank_name',
        'bank_branch',
        'bank_account',
        'notes',
        'is_active',
    ];

    protected $appends = ['type_label', 'pay_to'];

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    public function category()
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /** Payees that are not switched off (all of them until the is_active column exists). */
    public function scopeActive($query)
    {
        return self::hasColumn('is_active') ? $query->where(fn ($q) => $q->where('payees.is_active', true)->orWhereNull('payees.is_active')) : $query;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    /** "Paybill 888880 · acc 1234", "M-Pesa 0712…", "KCB · 1100…", "Cash", or null when not set. */
    public function getPayToAttribute(): ?string
    {
        $a = $this->attributes;

        return match ($a['payment_method'] ?? null) {
            'mpesa' => ($n = $a['mpesa_number'] ?? $a['phone'] ?? null) ? 'M-Pesa '.$n : 'M-Pesa',
            'paybill' => trim('Paybill '.($a['paybill_number'] ?? '').(! empty($a['paybill_account']) ? ' · acc '.$a['paybill_account'] : '')),
            'till' => trim('Till '.($a['till_number'] ?? '')),
            'bank' => implode(' · ', array_filter([$a['bank_name'] ?? null, $a['bank_branch'] ?? null, $a['bank_account'] ?? null])) ?: 'Bank',
            'cash' => 'Cash',
            default => null,
        };
    }

    public function isActive(): bool
    {
        return ! array_key_exists('is_active', $this->attributes) || $this->attributes['is_active'] === null || (bool) $this->attributes['is_active'];
    }

    /** payees columns, read once per request (the supplier columns may not be on live yet). */
    public static function hasColumn(string $column): bool
    {
        self::$columnCache ??= Schema::hasTable('payees') ? Schema::getColumnListing('payees') : [];

        return in_array($column, self::$columnCache, true);
    }

    /** Tests rebuild the table: forget the cached column list. */
    public static function flushColumns(): void
    {
        self::$columnCache = null;
    }

    private static ?array $columnCache = null;
}
