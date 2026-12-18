<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cloudflare Turnstile on each form, on by default once the keys are entered under Settings. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', fn (Blueprint $t) => $t->boolean('captcha')->default(true));
    }

    public function down(): void
    {
        Schema::table('forms', fn (Blueprint $t) => $t->dropColumn('captcha'));
    }
};
