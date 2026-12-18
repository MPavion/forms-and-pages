<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What happens after a form is finished: a page to go to, addresses to tell about each entry,
 * and a Google Sheet (through a Google Apps Script link) that gets a row per entry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $t) {
            $t->string('redirect_url', 250)->nullable();
            $t->string('notify_emails', 500)->nullable();
            $t->string('sheet_url', 250)->nullable();
        });
        Schema::table('entries', function (Blueprint $t) {
            $t->timestamp('sheet_sent_at')->nullable();
            $t->string('sheet_error', 250)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('forms', fn (Blueprint $t) => $t->dropColumn(['redirect_url', 'notify_emails', 'sheet_url']));
        Schema::table('entries', fn (Blueprint $t) => $t->dropColumn(['sheet_sent_at', 'sheet_error']));
    }
};
