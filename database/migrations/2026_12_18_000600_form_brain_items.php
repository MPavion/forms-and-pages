<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each published form has one item in Martin's brain describing it (never its answers). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $t) {
            $t->unsignedBigInteger('brain_item_id')->nullable();
            $t->timestamp('brain_synced_at')->nullable();
            $t->string('brain_error', 250)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $t) {
            $t->dropColumn(['brain_item_id', 'brain_synced_at', 'brain_error']);
        });
    }
};
