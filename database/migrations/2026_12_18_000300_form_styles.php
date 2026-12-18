<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Form styles: "standard" or the optional "sketch" (hand-drawn) style, set on a website and, if wanted, on a form.
 * Websites can also take their colour, fonts and logo from their brand item in Martin's brain.
 * Forms' old look values (soft, bold) were never used for anything, so every form now follows its website.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $t) {
            $t->string('look', 10)->nullable();
            $t->unsignedInteger('brain_item_id')->nullable(); // the website's brand item in Martin's brain
            $t->json('brain_brand')->nullable();              // what was read from it: colour, logo, fonts, style
            $t->timestamp('brain_synced_at')->nullable();
            $t->string('brain_error', 250)->nullable();
        });
        DB::table('forms')->whereNotIn('look', ['standard', 'sketch'])->orWhereNull('look')->update(['look' => 'site']);
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $t) {
            $t->dropColumn(['look', 'brain_item_id', 'brain_brand', 'brain_synced_at', 'brain_error']);
        });
        DB::table('forms')->where('look', 'site')->update(['look' => 'soft']);
    }
};
