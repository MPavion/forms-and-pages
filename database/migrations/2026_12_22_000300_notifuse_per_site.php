<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each website can have its own Notifuse workspace, so each brand's newsletter list stays apart. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $t) {
            $t->string('notifuse_workspace_id', 120)->nullable();
            $t->text('notifuse_api_key')->nullable(); // encrypted
        });
    }

    public function down(): void
    {
        Schema::table('sites', fn (Blueprint $t) => $t->dropColumn(['notifuse_workspace_id', 'notifuse_api_key']));
    }
};
