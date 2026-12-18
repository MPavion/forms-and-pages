<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The brain's own key (apart from the Leads key), and which AI made a draft through the brain. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $t) {
            $t->string('brain_key_hash', 64)->nullable()->index();
        });
        Schema::table('forms', function (Blueprint $t) {
            $t->string('made_by_ai', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $t) {
            $t->dropColumn('made_by_ai');
        });
        Schema::table('workspaces', function (Blueprint $t) {
            $t->dropIndex(['brain_key_hash']);
            $t->dropColumn('brain_key_hash');
        });
    }
};
