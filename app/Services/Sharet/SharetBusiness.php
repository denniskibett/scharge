<?php

namespace App\Services\Sharet;

use App\Models\CompanyIntegration;
use App\Services\Integrations;

/**
 * Each client gets a Sharet Pay business account set up alongside scharge, for sending money abroad (and between
 * Sharet accounts, free). Rent still settles to the client's own rails (Paybill, bank or M-Pesa): connecting this
 * account does not change where rent goes (purpose "business", mode stays "rail").
 *
 * Flow: POST /v1/connect/links -> the client signs up or signs in on Sharet and approves -> Sharet sends them back and
 * fires account.connected, and their Sharet ID is kept on the sharet_payouts row (sharet_account).
 */
class SharetBusiness
{
    public const OPEN_URL = 'https://sharet.africa';

    /** @return array{connected: bool, sharet_id: ?string, pending: bool} */
    public static function status(int $companyId): array
    {
        $row = CompanyIntegration::where('company_id', $companyId)->where('provider', 'sharet_payouts')->first();
        $id = $row?->get('sharet_account');

        return ['connected' => (bool) $id && $row?->get('connection_status') === 'active', 'sharet_id' => $id ?: null, 'pending' => $row?->get('connection_status') === 'pending'];
    }

    /** A fresh Sharet sign-up / connect link for this client (valid 7 days on Sharet's side), or null when Sharet is not set up. */
    public static function link(int $companyId, ?int $userId = null): ?string
    {
        $platform = Integrations::sharet();
        if (! $platform) {
            return null;
        }
        try {
            $res = SharetClient::fromIntegration($platform)->post('/connect/links', [
                'scopes' => ['collect'],
                'reference' => "scharge-business-{$companyId}",
                'return_url' => route('integrations.connected', ['company' => $companyId, 'purpose' => 'business']),
            ], "scharge-business-{$companyId}-".now()->format('YmdH'));
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
        if (! $res->successful() || ! $res->json('url')) {
            return null;
        }
        $row = CompanyIntegration::firstOrNew(['company_id' => $companyId, 'provider' => 'sharet_payouts']);
        $row->mergeCredentials(['connection_id' => $res->json('id'), 'connection_status' => $row->get('connection_status') === 'active' ? 'active' : 'pending',
            'connection_purpose' => 'business', 'mode' => $row->get('mode', 'rail')]);
        $row->enabled = true;
        if ($userId) {
            $row->updated_by = $userId;
        }
        $row->save();

        return (string) $res->json('url');
    }
}
