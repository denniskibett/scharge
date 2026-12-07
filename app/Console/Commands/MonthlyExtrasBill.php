<?php

namespace App\Console\Commands;

use App\Support\MonthlyExtras;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** On the 1st: one extras bill per client for last month (SMS above the allowance, AI users). App\Support\MonthlyExtras. */
class MonthlyExtrasBill extends Command
{
    protected $signature = 'billing:monthly-extras {--month= : YYYY-MM, default last month} {--dry-run}';

    protected $description = 'Bill last month\'s SMS above 5 per unit and AI assistant users, taken from settlements';

    public function handle(): int
    {
        $month = $this->option('month') ? Carbon::parse($this->option('month').'-01', 'Africa/Nairobi') : now('Africa/Nairobi')->subMonthNoOverflow()->startOfMonth();
        $n = 0;
        $total = 0.0;
        foreach (DB::table('companies')->where('lifecycle', 'customer')->pluck('id') as $id) {
            $x = MonthlyExtras::forMonth((int) $id, $month);
            if ($x['amount'] > 0 && MonthlyExtras::issue((int) $id, $month, (bool) $this->option('dry-run')) !== null) {
                $n++;
                $total += $x['amount'];
                $this->line("#{$id}: KES ".number_format($x['amount'])." ({$x['sms']} SMS, {$x['included']} included, {$x['seats']} AI users)");
            }
        }
        $this->info(($this->option('dry-run') ? '[dry run] ' : '')."{$n} extras bills for ".$month->format('F Y').', KES '.number_format($total));

        return self::SUCCESS;
    }
}
