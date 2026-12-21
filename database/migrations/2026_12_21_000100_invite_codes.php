<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Invitation codes for paid order forms: a code covers the whole order (Martin, 2026-12-12).
        Schema::create('invite_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('form_id')->nullable()->constrained()->nullOnDelete(); // null: any order form in the workspace
            $t->string('label', 120);           // who or what it is for, e.g. "Joe's Bakery, LinkedIn"
            $t->text('code');                   // encrypted, so Martin can copy it again
            $t->string('code_hash', 64)->unique();
            $t->unsignedInteger('max_uses')->nullable(); // 1 for a personal code; null for no limit
            $t->unsignedInteger('uses')->default(0);
            $t->timestamp('expires_at')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invite_codes');
    }
};
