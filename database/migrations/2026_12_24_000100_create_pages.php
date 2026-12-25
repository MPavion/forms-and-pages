<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pages made in the page builder, and each website's booking link for their booking buttons. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('site_id')->constrained()->restrictOnDelete(); // a website with pages can't be deleted by accident
            $t->string('name', 120);
            $t->string('slug', 80)->unique();
            $t->json('content');                       // the draft being edited: {sections, seo}
            $t->json('published')->nullable();         // the copy people see
            $t->timestamp('published_at')->nullable();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('sites', function (Blueprint $t) {
            $t->string('booking_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sites', fn (Blueprint $t) => $t->dropColumn('booking_url'));
        Schema::dropIfExists('pages');
    }
};
