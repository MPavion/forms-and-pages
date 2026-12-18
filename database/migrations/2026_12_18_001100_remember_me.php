<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Remember me": people who tick it get a key kept in their browser, so the next form on the same website
 * skips their name and email. Only the key's hash is stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', fn (Blueprint $t) => $t->boolean('remember_me')->default(false));
        Schema::create('remembered_people', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('key_hash', 64)->unique();
            $t->string('email');
            $t->string('first_name', 120)->nullable();
            $t->string('last_name', 120)->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('forgotten_at')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remembered_people');
        Schema::table('forms', fn (Blueprint $t) => $t->dropColumn('remember_me'));
    }
};
