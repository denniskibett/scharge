<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When staff want each greeting to go out (App\Support\GreetingSchedule; set on /admin/greetings/{key}/send).
 *   php artisan migrate --path=database/migrations/2026_12_31_120000_create_greeting_schedules.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('greeting_schedules')) {
            Schema::create('greeting_schedules', function (Blueprint $t) {
                $t->id();
                $t->string('greeting', 40)->unique();     // madaraka-2027: once a year each
                $t->string('occasion', 24);
                $t->timestamp('send_at')->nullable()->index();
                $t->string('status', 16);                 // scheduled | sending | sent | stopped | cancelled
                $t->unsignedInteger('people');            // how many it would have reached when it was scheduled
                $t->json('fills')->nullable();            // blanks in the wording, e.g. opening_date
                $t->string('result', 255)->nullable();
                $t->unsignedBigInteger('user_id')->nullable();   // who scheduled it
                $t->timestamps();
            });
        }
        // New Year 2027 went out on 31 December and was recorded under 2026
        if (! DB::table('greeting_sends')->where('greeting', 'newyear-2027')->exists()) {
            DB::table('greeting_sends')->where('greeting', 'newyear-2026')->where('created_at', '>=', '2026-12-30')->update(['greeting' => 'newyear-2027']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('greeting_schedules');
    }
};
