<?php

namespace App\Modules\CRM\Console;

use App\Models\Company;
use App\Modules\CRM\Support\TentativeAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Prepare tentative accounts: each developer, manager or agency linked to buildings on the map gets those buildings as
 * its prepared properties, so onboarding leaves only the units (Support\TentativeAccount).
 *
 *   crm:tentative-accounts --dry-run                 from the map links already in the CRM, counts only
 *   crm:tentative-accounts                           save
 *   crm:tentative-accounts --from=links.jsonl        research links: {"company_id": 123, "building_ids": [..], "source": ".."}
 *   crm:tentative-accounts --company=123             one company
 */
class TentativeAccounts extends Command
{
    protected $signature = 'crm:tentative-accounts {--from= : JSON Lines of company -> building links} {--company= : Only this company} {--dry-run : Count, save nothing}';

    protected $description = 'Prepare the properties of developers, managers and agencies from the buildings mapped to them, so onboarding leaves only the units';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $jobs = [];
        if ($file = $this->option('from')) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $l = json_decode($line, true);
                if (! empty($l['company_id']) && ! empty($l['building_ids'])) {
                    $jobs[(int) $l['company_id']] = ['ids' => array_merge($jobs[(int) $l['company_id']]['ids'] ?? [], array_map('intval', $l['building_ids'])), 'source' => $l['source'] ?? 'research links'];
                }
            }
        } else {
            $ids = $this->option('company') ? [(int) $this->option('company')] : DB::table('companies')->whereNotNull('crm_profile->managed_by_company_id')
                ->pluck('crm_profile')->map(fn ($p) => (int) (json_decode((string) $p, true)['managed_by_company_id'] ?? 0))->filter()->unique()->values()->all();
            foreach ($ids as $id) {
                $jobs[$id] = ['ids' => TentativeAccount::linkedBuildings($id), 'source' => 'map links in the CRM'];
            }
        }
        $companies = 0;
        $props = 0;
        foreach ($jobs as $id => $job) {
            $c = Company::withoutGlobalScopes()->find($id);
            if (! $c || ! $job['ids'] || $c->lifecycle !== 'prospect') {
                continue;   // customers already have accounts
            }
            $r = TentativeAccount::prepare($c, array_values(array_unique($job['ids'])), $job['source'], $dry);
            if ($r['added']) {
                $companies++;
                $props += $r['added'];
                $this->line("#{$id} {$c->name}: +{$r['added']} properties ({$r['total']} prepared)");
            }
        }
        $this->info(($dry ? '[dry run] ' : '')."{$companies} companies prepared with {$props} properties.");

        return self::SUCCESS;
    }
}
