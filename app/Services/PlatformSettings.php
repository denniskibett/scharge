<?php

namespace App\Services;

use App\Models\CompanyIntegration;
use Illuminate\Support\Facades\Cache;

/**
 * Money settings scharge staff change on screen (System › Money, /system/money) instead of in code: rent advance terms
 * and settlement rules. Saved as one platform row in company_integrations (provider platform_money, encrypted) and laid
 * over config/credit.php and config/settlement.php on every request (AppServiceProvider::boot). Config files hold the defaults.
 */
class PlatformSettings
{
    public const PROVIDER = 'platform_money';

    public const KEYS = [
        'credit.enabled', 'credit.rate_monthly', 'credit.term_months', 'credit.terms', 'credit.limits', 'credit.minimum',
        'settlement.sweep_every_hours', 'settlement.hours', 'settlement.rails_for_all', 'settlement.charges.enabled',
        'settlement.charges.markup_percent', 'settlement.charges.sharet_business_share', 'settlement.deduct_subscription', 'settlement.notify',
        'settlement.processing.enabled', 'settlement.processing.percent', 'settlement.processing.default_pricing', 'settlement.processing.add_transaction_charge',
        'packages.sms.included_per_unit', 'packages.sms.extra_price', 'packages.ai_seat.price',
    ];

    /** Saved overrides (dot keys => value). */
    public static function values(): array
    {
        try {
            return Cache::rememberForever('platform_money_settings', function () {
                $row = CompanyIntegration::whereNull('company_id')->where('provider', self::PROVIDER)->latest('id')->first();

                return (array) ($row?->get('values') ?? []);
            });
        } catch (\Throwable) {
            return [];
        }
    }

    public static function apply(): void
    {
        foreach (self::values() as $key => $value) {
            if (in_array($key, self::KEYS, true)) {
                config([$key => $value]);
            }
        }
    }

    /** Save what staff set (only known keys) and apply it at once. */
    public static function save(array $values, ?int $userId): void
    {
        $values = array_intersect_key($values, array_flip(self::KEYS));
        $row = CompanyIntegration::firstOrNew(['company_id' => null, 'provider' => self::PROVIDER]);
        $row->mergeCredentials(['values' => array_merge((array) $row->get('values', []), $values), 'saved_at' => now()->toIso8601String()]);
        $row->enabled = true;
        $row->updated_by = $userId;
        $row->save();
        Cache::forget('platform_money_settings');
        self::apply();
    }
}
