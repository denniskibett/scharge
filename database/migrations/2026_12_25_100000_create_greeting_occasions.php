<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The greetings calendar (App\Support\Occasion): public holidays, other days worth marking and the company's own days, with
 * the wording of each email. Starts from database/data/greeting-occasions.json; staff edit it on /admin/greetings.
 * Also adds who viewed each greeting to greeting_sends.
 *   php artisan migrate --path=database/migrations/2026_12_25_100000_create_greeting_occasions.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('greeting_sends', 'views')) {
            Schema::table('greeting_sends', function (Blueprint $t) {
                $t->unsignedInteger('views')->default(0);
                $t->timestamp('first_viewed_at')->nullable();
                $t->timestamp('last_viewed_at')->nullable();
            });
        }
        if (! Schema::hasTable('greeting_occasions')) {
            Schema::create('greeting_occasions', function (Blueprint $t) {
                $t->id();
                $t->string('key', 24)->unique();          // eidfitr; its sends are recorded as eidfitr-2027
                $t->string('name', 80);
                $t->string('kind', 16);                   // public | observance | business
                $t->string('audience', 16);               // everyone | staff | person (birthdays and the like)
                $t->string('rule', 24);                   // fixed:12-25 | easter:-2 | nth:5-7-2 (month, weekday 1-7, which one) | set | person
                $t->date('date_on')->nullable();          // the day, for rule "set": typed in each year
                $t->string('note', 191)->nullable();
                $t->string('alt', 191)->nullable();       // describes the picture public/images/email/greetings/{key}.png
                $t->string('subject', 150);
                $t->string('heading', 150);
                $t->text('body_1');
                $t->text('body_2');
                $t->boolean('enabled')->default(true);
                $t->timestamps();
            });
        }
        foreach (json_decode(file_get_contents(database_path('data/greeting-occasions.json')), true) as $row) {
            DB::table('greeting_occasions')->insertOrIgnore($row + ['created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('greeting_occasions');
        Schema::table('greeting_sends', fn (Blueprint $t) => $t->dropColumn(['views', 'first_viewed_at', 'last_viewed_at']));
    }
};
