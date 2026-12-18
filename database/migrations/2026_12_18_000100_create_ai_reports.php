<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI reports: a report guide per form (how the AI should read the answers and what to write),
 * the report written for each finished entry, and the AI's daily use and cost (for the monthly cap).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_guides', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('form_id')->unique()->constrained()->cascadeOnDelete();
            $t->boolean('active')->default(false);
            $t->string('provider', 20)->nullable();        // anthropic, gemini, openai; null = the default under Settings
            $t->string('model', 80)->nullable();           // null = the provider's default model
            $t->string('backup_provider', 20)->nullable(); // tried when the first one fails
            $t->longText('guide')->nullable();             // Martin's (or Claude's) instructions for this form
            $t->json('brain_items')->nullable();           // brain item ids holding the marking criteria
            $t->text('disclaimer')->nullable();            // shown under every report, word for word
            $t->boolean('hold_for_review')->default(true);
            $t->unsignedSmallInteger('min_answers')->default(3); // fewer answered questions than this: no report (no thin reports)
            $t->timestamps();
        });

        Schema::create('entry_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entry_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('report_guide_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('queued');   // queued, writing, held, ready, skipped, failed, over_cap
            $t->string('provider', 20)->nullable();
            $t->string('model', 80)->nullable();
            $t->string('title')->nullable();
            $t->text('summary')->nullable();
            $t->json('sections')->nullable();             // [{heading, body}]
            $t->json('inputs')->nullable();               // what it was written from: brain items (id, title), guide date
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->unsignedBigInteger('cost_micro_usd')->default(0);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->text('error')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->boolean('edited')->default(false);
            $t->timestamp('written_at')->nullable();
            $t->timestamp('emailed_at')->nullable();
            $t->timestamps();
            $t->index('status');
        });

        Schema::create('ai_usage', function (Blueprint $t) {
            $t->id();
            $t->string('day', 10);
            $t->string('provider', 20);
            $t->string('model', 80);
            $t->unsignedInteger('calls')->default(0);
            $t->unsignedBigInteger('input_tokens')->default(0);
            $t->unsignedBigInteger('output_tokens')->default(0);
            $t->unsignedBigInteger('cost_micro_usd')->default(0);
            $t->timestamps();
            $t->unique(['day', 'provider', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
        Schema::dropIfExists('entry_reports');
        Schema::dropIfExists('report_guides');
    }
};
