<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI reports, parts 2 and 3: a series of personal follow-up emails per report (only for people who ticked the form's
 * agreement box), results sent to the newsletter app Notifuse (only for people who ticked its box), and a PDF copy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_guides', function (Blueprint $t) {
            $t->unsignedTinyInteger('email_count')->default(0);   // follow-up emails after the "report ready" email; 0 = none
            $t->unsignedTinyInteger('email_gap_days')->default(3);
            $t->text('email_guide')->nullable();                   // what the follow-ups should do
            $t->string('email_consent_field', 60)->nullable();     // question key: ticked = yes to the follow-ups
            $t->string('newsletter_field', 60)->nullable();        // question key: ticked = yes to the newsletter (Notifuse)
            $t->string('notifuse_list', 120)->nullable();          // Notifuse list id for this survey
            $t->string('notifuse_key', 60)->nullable();            // this survey's name inside the contact's "assessments" field
            $t->boolean('notifuse_answers')->default(true);        // also send their answers (Martin: every answer)
            $t->boolean('pdf')->default(false);                    // attach a PDF to the "report ready" email
        });

        Schema::table('entry_reports', function (Blueprint $t) {
            $t->string('pdf_path')->nullable();
        });

        Schema::create('entry_report_emails', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entry_report_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('position');
            $t->string('subject');
            $t->text('body');
            $t->unsignedTinyInteger('spam_score')->default(0);
            $t->unsignedTinyInteger('ai_score')->default(0);
            $t->string('notes', 500)->nullable();
            $t->string('status', 20)->default('waiting');           // waiting, sent, stopped
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['entry_report_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entry_report_emails');
        Schema::table('entry_reports', fn (Blueprint $t) => $t->dropColumn('pdf_path'));
        Schema::table('report_guides', fn (Blueprint $t) => $t->dropColumn(['email_count', 'email_gap_days', 'email_guide', 'email_consent_field',
            'newsletter_field', 'notifuse_list', 'notifuse_key', 'notifuse_answers', 'pdf']));
    }
};
