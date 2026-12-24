<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', fn (Blueprint $t) => $t->boolean('save_later')->default(false));
    }

    public function down(): void
    {
        Schema::table('forms', fn (Blueprint $t) => $t->dropColumn('save_later'));
    }
};
