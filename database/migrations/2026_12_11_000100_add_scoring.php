<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quizzes and self-assessments: how answers are scored and which result each score gives, and the result each person got. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', fn (Blueprint $t) => $t->json('scoring')->nullable()->after('steps'));
        Schema::table('form_versions', fn (Blueprint $t) => $t->json('scoring')->nullable()->after('steps'));
        Schema::table('entries', fn (Blueprint $t) => $t->json('scores')->nullable()->after('answers'));
    }

    public function down(): void
    {
        Schema::table('forms', fn (Blueprint $t) => $t->dropColumn('scoring'));
        Schema::table('form_versions', fn (Blueprint $t) => $t->dropColumn('scoring'));
        Schema::table('entries', fn (Blueprint $t) => $t->dropColumn('scores'));
    }
};
