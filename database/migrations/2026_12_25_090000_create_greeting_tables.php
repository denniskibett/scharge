<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Greetings to every user (App\Support\Greeting). email_opt_outs: addresses that pressed Unsubscribe in one.
 * greeting_sends: who was already sent which greeting, so a second run never emails anyone twice.
 *   php artisan migrate --path=database/migrations/2026_12_25_090000_create_greeting_tables.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('email_opt_outs')) {
            Schema::create('email_opt_outs', function (Blueprint $t) {
                $t->id();
                $t->string('email', 191)->unique();
                $t->unsignedBigInteger('user_id')->index();
                $t->string('via', 16)->default('link');   // link | one-click
                $t->timestamp('created_at')->nullable();
            });
        }
        if (! Schema::hasTable('greeting_sends')) {
            Schema::create('greeting_sends', function (Blueprint $t) {
                $t->id();
                $t->string('greeting', 32);               // christmas-2026
                $t->string('email', 191);
                $t->unsignedBigInteger('user_id')->index();
                $t->timestamp('created_at')->nullable();
                $t->unique(['greeting', 'email']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('greeting_sends');
        Schema::dropIfExists('email_opt_outs');
    }
};
