<?php

namespace Tests\Unit;

use App\Modules\CRM\Support\ProblemCost;
use Tests\TestCase;

/** Problem-first demo: their own numbers become a monthly cost, a cautious saving and a net figure after scharge's fee. */
class ProblemCostTest extends TestCase
{
    public function test_their_numbers_become_a_cost_a_saving_and_a_net_figure_after_our_fee(): void
    {
        config(['settlement.processing.percent' => 0.75]);
        // 100 units at KES 20,000, 10 vacant; 44 hours chasing at KES 35,200 a month of staff time (KES 200 an hour).
        $e = ProblemCost::estimate('rent', ['chasing' => 44, 'arrears' => 100000, 'unknown' => 5], 35200, 100, 20000, 10);

        $this->assertSame(['chasing', 'arrears'], array_column($e['lines'], 'key'));
        $this->assertSame([8800, 100000], array_column($e['lines'], 'cost'));
        $this->assertSame([6160, 25000], array_column($e['lines'], 'saving'));         // 70% and 25%
        $this->assertSame(108800, $e['cost']);
        $this->assertSame(13500, $e['fee']);                                           // 0.75% of 90 let units x 20,000
        $this->assertSame(31160 - 13500, $e['saving']);
        $this->assertStringContainsString('small transaction charge', $e['fee_label']);  // never itemised
    }

    public function test_without_a_rent_the_fee_is_per_unit_and_groups_follow_the_role(): void
    {
        $this->assertSame('shortstay', ProblemCost::group('bnb_host'));
        $this->assertSame('developer', ProblemCost::group('developer'));
        $this->assertSame('shortstay', ProblemCost::group('owner', ['Short-stay' => 3]));
        $this->assertSame('rent', ProblemCost::group('agent'));

        [$fee] = ProblemCost::fee('rent', 50);
        $this->assertGreaterThan(0, $fee);
        $e = ProblemCost::estimate('rent', [], null, 50);
        $this->assertSame([[], 0, ProblemCost::DEFAULT_STAFF_COST], [$e['lines'], $e['cost'], $e['staff_cost']]);
    }
}
