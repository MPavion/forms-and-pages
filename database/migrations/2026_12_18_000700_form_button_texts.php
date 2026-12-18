<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The wording of a form's Submit, Next and Back buttons (Martin's gap list, 2026-12-18). Empty means the defaults. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $t) {
            $t->json('button_texts')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $t) {
            $t->dropColumn('button_texts');
        });
    }
};
