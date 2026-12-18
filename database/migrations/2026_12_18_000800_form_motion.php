<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Animation for forms: none, subtle or lively. Websites choose one (blank means subtle);
 * forms follow their website unless they pick their own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', fn (Blueprint $t) => $t->string('motion', 10)->default('site'));
        Schema::table('sites', fn (Blueprint $t) => $t->string('motion', 10)->nullable());
    }

    public function down(): void
    {
        Schema::table('forms', fn (Blueprint $t) => $t->dropColumn('motion'));
        Schema::table('sites', fn (Blueprint $t) => $t->dropColumn('motion'));
    }
};
