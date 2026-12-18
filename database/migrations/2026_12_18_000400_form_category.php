<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What kind of form it is (administrative, self-assessment, other), for the forms list filter. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $t) {
            $t->string('category', 30)->default('other')->index();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $t) {
            $t->dropIndex(['category']);
            $t->dropColumn('category');
        });
    }
};
