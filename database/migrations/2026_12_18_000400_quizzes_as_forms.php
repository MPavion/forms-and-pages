<?php

use App\Models\Form;
use App\Models\Site;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormScoring;
use App\Services\Forms\MartinPavionQuizzes;
use Illuminate\Database\Migrations\Migration;

/**
 * Forms first, templates later (Martin, 2026-12-18): the ADHD and Blocks quizzes, until now only templates,
 * become real forms on martinpavion.com as unpublished drafts. A quiz is skipped when a form like it already
 * exists, so nothing Martin made is touched or doubled. Rolling back removes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $site = Site::where('name', 'like', '%martinpavion%')->orWhere('domains', 'like', '%martinpavion.com%')->orderBy('id')->first();
        if (! $site) {
            return;
        }
        $quizzes = [
            ['name' => 'ADHD Self-Assessment', 'like' => ['%adhd%'], 'data' => MartinPavionQuizzes::adhd()],
            ['name' => 'Blocks to Success quiz', 'like' => ['%block%'], 'data' => MartinPavionQuizzes::blocks()],
        ];
        foreach ($quizzes as $q) {
            $exists = Form::where('workspace_id', $site->workspace_id)->where(function ($w) use ($q) {
                foreach ($q['like'] as $like) {
                    $w->orWhere('name', 'like', $like)->orWhere('headline', 'like', $like)->orWhere('slug', 'like', $like);
                }
            })->exists();
            if ($exists) {
                continue;
            }
            $t = $q['data'];
            Form::create(['workspace_id' => $site->workspace_id, 'site_id' => $site->id, 'name' => $q['name'],
                'headline' => $t['headline'], 'intro' => $t['intro'] ?? null, 'thank_you' => $t['thank_you'] ?? null,
                'steps' => FormSchema::clean($t['steps']), 'scoring' => FormScoring::clean($t['scoring'] ?? null)]);
        }
    }

    public function down(): void {}
};
