<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The form service: workspaces (accounts), the websites forms appear on, forms and their published
 * versions, each person's entry, uploaded files, step events for drop-off reports, and the do-not-email list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('api_key_hash', 64)->nullable()->unique(); // sha256 of the key other systems (Leads) use
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('is_admin')->default(false);
            $t->text('app_authentication_secret')->nullable();
            $t->text('app_authentication_recovery_codes')->nullable();
        });

        Schema::create('sites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->text('domains')->nullable();          // one per line; each may show this site's forms
            $t->string('from_name')->nullable();      // emails to people who fill in a form
            $t->string('from_email')->nullable();     // must be on a domain verified in Resend
            $t->string('reply_to')->nullable();
            $t->string('controller_name')->nullable();     // who is responsible for the data
            $t->string('controller_details')->nullable();  // company number and address
            $t->string('privacy_email')->nullable();
            $t->timestamps();
        });

        Schema::create('forms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('headline');
            $t->text('intro')->nullable();
            $t->text('thank_you')->nullable();
            $t->json('steps');                         // the draft; published copies live in form_versions
            $t->unsignedBigInteger('published_version_id')->nullable();
            $t->string('logo_url')->nullable();
            $t->string('brand_colour', 7)->nullable();
            $t->string('look', 10)->default('soft');   // soft, bold
            $t->string('font', 12)->default('system'); // system, inter, grotesque
            $t->text('embed_sites')->nullable();       // extra sites on top of the site's domains
            $t->string('webhook_url', 500)->nullable();
            $t->text('webhook_secret')->nullable();
            $t->boolean('webhook_on_abandon')->default(false);
            $t->string('controller_name')->nullable();
            $t->string('controller_details')->nullable();
            $t->string('privacy_email')->nullable();
            $t->unsignedSmallInteger('first_reminder_after_hours')->default(1);
            $t->unsignedSmallInteger('reminder_every_days')->default(2);
            $t->unsignedTinyInteger('max_reminders')->default(2);
            $t->unsignedSmallInteger('delete_files_after_days')->default(90);
            $t->boolean('active')->default(true);
            $t->string('imported_from', 40)->nullable(); // e.g. leads:12
            $t->timestamps();
        });

        Schema::create('form_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('form_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->json('steps');
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['form_id', 'number']);
        });

        Schema::create('entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('form_id')->constrained()->cascadeOnDelete();
            $t->foreignId('form_version_id')->nullable()->constrained()->nullOnDelete();
            $t->string('token', 40)->unique();
            $t->string('external_ref', 100)->nullable()->index(); // e.g. the Leads lead id a private link was made for
            $t->json('prefill')->nullable();          // what the other system already knew
            $t->json('answers')->nullable();
            $t->json('meta')->nullable();             // utm, referrer, source page, consent wording ticked
            $t->unsignedTinyInteger('page_reached')->default(0);
            $t->string('status', 20)->default('sent'); // sent, opened, started, awaiting_documents, completed
            $t->string('email')->nullable()->index();  // as soon as they type it, for reminders
            $t->timestamp('opened_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('last_activity_at')->nullable();
            $t->timestamp('abandoned_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->unsignedTinyInteger('reminders_sent')->default(0);
            $t->timestamp('last_reminded_at')->nullable();
            $t->timestamp('upload_link_sent_at')->nullable();
            $t->timestamp('unsubscribed_at')->nullable();
            $t->timestamp('files_deleted_at')->nullable();
            $t->timestamp('webhook_sent_at')->nullable();
            $t->string('webhook_error', 250)->nullable();
            $t->timestamps();
            $t->index(['form_id', 'status']);
        });

        Schema::create('entry_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $t->string('field', 60);
            $t->string('path');
            $t->string('name', 150);
            $t->unsignedInteger('size')->nullable();
            $t->timestamp('deleted_at')->nullable();
            $t->timestamps();
        });

        Schema::create('form_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('form_id')->constrained()->cascadeOnDelete();
            $t->foreignId('entry_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('type', 30); // view, start, step, abandon, complete, reminder, unsubscribe
            $t->unsignedTinyInteger('step')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['form_id', 'type', 'created_at']);
        });

        Schema::create('suppressions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('email');
            $t->string('reason', 30); // unsubscribed, bounced, complained, manual
            $t->timestamps();
            $t->unique(['workspace_id', 'email']);
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable(); // encrypted
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('suppressions');
        Schema::dropIfExists('form_events');
        Schema::dropIfExists('entry_files');
        Schema::dropIfExists('entries');
        Schema::dropIfExists('form_versions');
        Schema::dropIfExists('forms');
        Schema::dropIfExists('sites');
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('workspace_id'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_admin', 'app_authentication_secret', 'app_authentication_recovery_codes']));
        Schema::dropIfExists('workspaces');
    }
};
