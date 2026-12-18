<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One form can be shown on several websites, each in its own look:
 * - sites get a short name for links (slug) and their own logo, colour and font;
 * - form_site lists the extra websites a form is also on (its main one stays forms.site_id);
 * - each entry remembers the website the person used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $t) {
            $t->string('slug', 60)->nullable()->after('name');
            $t->string('logo_url', 250)->nullable();
            $t->string('brand_colour', 7)->nullable();
            $t->string('font', 20)->nullable();
            $t->unique(['workspace_id', 'slug']);
        });

        foreach (DB::table('sites')->orderBy('id')->get(['id', 'workspace_id', 'name']) as $site) {
            $base = Str::slug(str_replace('.', ' ', (string) $site->name)) ?: 'site'; // "martinpavion.com" → "martinpavion-com"
            $slug = $base;
            for ($i = 2; DB::table('sites')->where('workspace_id', $site->workspace_id)->where('slug', $slug)->exists(); $i++) {
                $slug = $base.'-'.$i;
            }
            DB::table('sites')->where('id', $site->id)->update(['slug' => $slug]);
        }

        Schema::create('form_site', function (Blueprint $t) {
            $t->foreignId('form_id')->constrained()->cascadeOnDelete();
            $t->foreignId('site_id')->constrained()->cascadeOnDelete();
            $t->primary(['form_id', 'site_id']);
        });

        Schema::table('entries', function (Blueprint $t) {
            $t->foreignId('site_id')->nullable()->after('form_version_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $t) {
            $t->dropConstrainedForeignId('site_id');
        });
        Schema::dropIfExists('form_site');
        Schema::table('sites', function (Blueprint $t) {
            $t->dropUnique(['workspace_id', 'slug']);
            $t->dropColumn(['slug', 'logo_url', 'brand_colour', 'font']);
        });
    }
};
