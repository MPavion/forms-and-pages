<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A landing page per form (draft and published copy), and a key for YEUK Marketing that can only make drafts and read totals. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('form_id')->unique()->constrained()->cascadeOnDelete();
            $t->json('content');                       // the draft being edited
            $t->json('published')->nullable();         // the copy people see
            $t->timestamp('published_at')->nullable();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('made_by_ai', 40)->nullable();
            $t->timestamps();
        });
        Schema::table('workspaces', function (Blueprint $t) {
            $t->string('planner_key_hash', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $t) {
            $t->dropIndex(['planner_key_hash']);
            $t->dropColumn('planner_key_hash');
        });
        Schema::dropIfExists('landing_pages');
    }
};
