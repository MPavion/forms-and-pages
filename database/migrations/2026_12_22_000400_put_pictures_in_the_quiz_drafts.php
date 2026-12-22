<?php

use App\Models\Form;
use Illuminate\Database\Migrations\Migration;

/**
 * Puts a picture at the top of every step of the 30 sign-up quizzes made on 2026-12-22. Only drafts nobody has
 * published yet are touched; words, questions and scoring stay as they are.
 */
return new class extends Migration
{
    /** Form slug => picture name (public/forms/pictures) and the website whose last-step picture it gets. */
    public const QUIZZES = [
        'could-you-be-hypnotised-noyxh' => ['hypnotised', 'mp'],
        'hypnosis-fact-or-fiction-uqaz0' => ['hypnosis-facts', 'mp'],
        'do-you-see-it-hear-it-or-feel-it-pg9rf' => ['see-hear-feel', 'mp'],
        'are-you-overdoing-your-best-quality-bhppa' => ['overdoing', 'mp'],
        'youve-got-your-via-top-five-now-what-khovu' => ['via-top-five', 'mp'],
        'how-do-you-explain-a-bad-day-mbkxk' => ['bad-day', 'mp'],
        'whos-driving-your-life-rqhoe' => ['whos-driving', 'mp'],
        'how-well-do-you-bounce-back-rkkth' => ['bounce-back', 'mp'],
        'what-kind-of-worrier-are-you-z1klu' => ['worrier', 'mp'],
        'which-part-of-happiness-are-you-missing-vk4sf' => ['happiness-missing', 'mp'],
        'how-good-are-you-at-saying-no-rpu7o' => ['saying-no', 'mp'],
        'what-really-makes-people-happy-t5oih' => ['what-makes-happy', 'mp'],
        'whats-your-attachment-style-muyg5' => ['attachment', 'mp'],
        'how-well-do-you-perform-under-pressure-1c9ou' => ['pressure', 'mp'],
        'what-therapy-would-work-best-for-you-torxv' => ['which-therapy', 'mp'],
        'coaching-therapy-mentoring-teaching-o-doka7' => ['coach-or-therapist', 'mp'],
        'how-well-do-you-know-dolores-cannon-naoce' => ['dolores', 'sjw'],
        'which-of-dolores-cannons-three-waves-so-dkyn3' => ['three-waves', 'sjw'],
        'are-you-an-old-soul-ksjbb' => ['old-soul', 'sjw'],
        'what-happens-between-lives-uiplw' => ['between-lives', 'sjw'],
        'past-life-life-between-lives-or-meeting-vceow' => ['which-session', 'sjw'],
        'are-you-ready-for-a-past-life-session-ebn9h' => ['past-life-ready', 'sjw'],
        'how-do-your-guides-get-through-to-you-9ypgh' => ['guides', 'sjw'],
        'is-it-healing-or-hiding-gghe4' => ['healing-hiding', 'sjw'],
        'believer-sceptic-or-somewhere-in-betwee-mc0gu' => ['believer-sceptic', 'sjw'],
        'how-intuitive-are-you-lxjec' => ['intuitive', 'sjw'],
        'is-your-business-paying-too-much-for-ene-xafri' => ['energy', 'cmub'],
        'would-you-spot-a-bad-utility-contract-yjcpk' => ['bad-contract', 'cmub'],
        'how-much-of-your-waste-bill-is-rubbish-yksmo' => ['waste', 'cmub'],
        'which-bill-should-you-tackle-first-cv7j8' => ['which-bill', 'cmub'],
    ];

    private const BASE = 'https://formsandpages.com/f/pictures/';

    public function up(): void
    {
        Form::query()->whereIn('slug', array_keys(self::QUIZZES))->whereNull('published_version_id')->get()->each(function (Form $form) {
            [$picture, $site] = self::QUIZZES[$form->slug];
            $steps = array_values($form->steps ?? []);
            $last = count($steps) - 1;
            foreach ($steps as $i => $step) {
                $fields = collect($step['fields'] ?? [])->reject(fn ($f) => ($f['type'] ?? null) === 'image' && str_starts_with((string) ($f['src'] ?? ''), self::BASE));
                $name = $i === $last ? "ready-{$site}" : $picture.'-'.min($i + 1, 3);
                $steps[$i]['fields'] = $fields->prepend(['key' => 'quiz_picture_'.($i + 1), 'type' => 'image', 'label' => '', 'src' => self::BASE.$name.'.webp'])->values()->all();
            }
            $form->update(['steps' => $steps]);
        });
    }

    public function down(): void
    {
        // The pictures can be taken out in the builder; nothing else was changed.
    }
};
