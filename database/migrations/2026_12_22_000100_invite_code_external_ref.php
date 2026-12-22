<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Codes Martin's Leads asks for, one per business it emails (Martin, 2026-12-21): its own reference, e.g. "lead:123".
        Schema::table('invite_codes', function (Blueprint $t) {
            $t->string('external_ref', 100)->nullable()->after('label');
            $t->index(['workspace_id', 'external_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('invite_codes', function (Blueprint $t) {
            $t->dropIndex(['workspace_id', 'external_ref']);
            $t->dropColumn('external_ref');
        });
    }
};
