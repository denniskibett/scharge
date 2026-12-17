<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Staff two-step sign-in (App\Support\TwoFactor): encrypted authenticator secret and recovery codes.
// Each column only if missing (production's users table was not built by this repo: SYSTEM_AUDIT.md §2).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            Schema::hasColumn('users', 'two_factor_secret') || $t->text('two_factor_secret')->nullable();
            Schema::hasColumn('users', 'two_factor_recovery_codes') || $t->text('two_factor_recovery_codes')->nullable();
            Schema::hasColumn('users', 'two_factor_confirmed_at') || $t->timestamp('two_factor_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']));
    }
};
