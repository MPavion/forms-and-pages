<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Private forms: answers encrypted, kept away from AI and other systems, and deleted on a schedule. Off for every existing form. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $t) {
            $t->boolean('private_answers')->default(false);
            $t->unsignedSmallInteger('delete_entries_after_months')->nullable(); // counted from the last session
        });
        Schema::table('entries', function (Blueprint $t) {
            $t->date('last_session_on')->nullable();
            $t->text('hold_reason')->nullable();             // encrypted; while set, the entry is never deleted by the schedule
            $t->date('hold_until')->nullable();              // when to look at the hold again
            $t->timestamp('hold_reminded_at')->nullable();
            $t->timestamp('deletion_notice_at')->nullable(); // when the admins were told it is about to be deleted
        });
        // What was deleted, never what it said. No foreign keys: a row outlives the entry and the form.
        Schema::create('entry_deletions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('workspace_id')->index();
            $t->unsignedBigInteger('form_id')->index();
            $t->unsignedBigInteger('entry_id');
            $t->string('form_name');
            $t->unsignedInteger('files')->default(0);
            $t->string('reason', 20); // schedule, empty, admin
            $t->boolean('ok');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entry_deletions');
        Schema::table('entries', fn (Blueprint $t) => $t->dropColumn(['last_session_on', 'hold_reason', 'hold_until', 'hold_reminded_at', 'deletion_notice_at']));
        Schema::table('forms', fn (Blueprint $t) => $t->dropColumn(['private_answers', 'delete_entries_after_months']));
    }
};
