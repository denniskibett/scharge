<?php

namespace Tests\Feature;

use App\Support\HotelPricing;
use App\Support\UnitPricing;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Hotels pay by occupancy: 2 booked nights = 1 billable day at the room rate ÷ 15 (App\Support\HotelPricing). */
class HotelPricingTest extends RentSchemaTestCase
{
    private int $co;

    private array $rooms;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('bookings');
        Schema::create('bookings', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id')->nullable(), $t->unsignedBigInteger('unit_id'), $t->string('source')->nullable(),
            $t->string('external_uid')->nullable(), $t->string('guest_name')->nullable(), $t->date('check_in'), $t->date('check_out'), $t->decimal('amount', 12, 2)->nullable(),
            $t->string('status')->default('confirmed'), $t->timestamps()]);
        config(['packages.price_list.free_units' => 0, 'packages.price_list.minimum' => 0, 'packages.price_list.volume' => []]);
        $made = $this->company('Elsa Hotel', [['rent_amount' => 1], ['rent_amount' => 1], ['rent_amount' => 1]], automation: false);
        $this->co = $made['company'];
        $this->rooms = DB::table('tenancies')->whereIn('id', $made['tenancies'])->pluck('unit_id')->all();
        DB::table('units')->whereIn('id', $this->rooms)->update(['stay_type' => 'short_stay']);
        Carbon::setTestNow(Carbon::parse('2026-11-30 12:00', 'Africa/Nairobi'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function book(int $unit, string $in, string $out, string $status = 'confirmed'): void
    {
        DB::table('bookings')->insert(['company_id' => $this->co, 'unit_id' => $unit, 'check_in' => $in, 'check_out' => $out, 'status' => $status]);
    }

    public function test_rooms_pay_by_occupancy_two_nights_one_day(): void
    {
        $this->book($this->rooms[0], '2026-11-01', '2026-12-01');   // 30 nights = 15 days: full rate
        $this->book($this->rooms[1], '2026-11-05', '2026-11-25');   // 20 nights = 10 days: 2/3 of the rate
        $this->book($this->rooms[1], '2026-11-10', '2026-11-12');   // overlaps: counted once
        $this->book($this->rooms[2], '2026-11-03', '2026-11-08', 'cancelled');   // cancelled: empty room pays nothing
        $h = HotelPricing::forCompany($this->co);
        $this->assertSame([3, 50, 25], [$h['rooms'], $h['nights'], $h['days']]);
        $m = UnitPricing::month($this->co, 300);
        // 300 + 300 × 10/15 + 0 = 500
        $this->assertSame(500.0, $m['amount']);
        $this->assertStringContainsString('Rooms by occupancy', $m['lines'][0]['month']);
        $this->assertSame(900.0, UnitPricing::month($this->co, 300, null, true)['amount'], 'the most they pay: every room booked all month');
    }

    public function test_a_hotel_without_bookings_in_scharge_stays_on_the_flat_fee(): void
    {
        $this->assertNull(HotelPricing::forCompany($this->co));
        $this->assertSame(900.0, UnitPricing::month($this->co, 300)['amount']);
    }
}
