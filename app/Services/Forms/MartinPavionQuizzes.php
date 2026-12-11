<?php

namespace App\Services\Forms;

/**
 * The two self-assessments from martinpavion.com, moved from Fluent Forms (2026-12-11). Questions and the ADHD result
 * texts are copied from the live pages; the "Blocks to Success" result texts were not on the site and are drafts for
 * Martin to rewrite. Lines starting "MARTIN:" are placeholders he must replace before publishing.
 */
class MartinPavionQuizzes
{
    /** The ADHD reflection, adapted from the DIVA 2.0 (18 questions, two totals, counts of "often" answers). */
    public static function adhd(): array
    {
        $scale = fn (string $often) => [
            ['value' => 'never', 'label' => 'Never — this doesn\'t sound like me', 'score' => 0],
            ['value' => 'rarely', 'label' => 'Rarely — once in a while, but not really', 'score' => 1],
            ['value' => 'sometimes', 'label' => 'Sometimes — depends on the day', 'score' => 2],
            ['value' => 'often', 'label' => 'Often — yes, this is pretty familiar', 'score' => 3, 'scores' => [$often => 1]],
            ['value' => 'very_often', 'label' => 'Very often — this is basically my default', 'score' => 4, 'scores' => [$often => 1]],
        ];
        $q = fn (string $key, string $label, string $group, ?array $section = null) => ['title' => $section[0] ?? 'Your reflection', 'fields' => array_values(array_filter([
            filled($section[1] ?? null) ? ['key' => $key.'_intro', 'type' => 'info', 'label' => $section[1]] : null,
            ['key' => $key, 'type' => 'radio', 'label' => $label, 'required' => true, 'score_group' => $group,
                'options' => $scale($group === 'inattention' ? 'often_inattention' : 'often_hyperactivity')],
        ]))];
        $a = 'inattention';
        $h = 'hyperactivity';

        return [
            'headline' => 'ADHD Self-Assessment',
            'intro' => 'Curious whether ADHD might be part of your story?',
            'thank_you' => 'Here’s what your reflection is saying.',
            'steps' => [
                ['title' => 'Before you start', 'fields' => [
                    ['key' => 'about', 'type' => 'info', 'label' => 'A 5-minute reflection on 18 patterns common in adult ADHD — based on the same criteria clinicians use, rewritten in plain English. There are no right or wrong answers. Just notice what feels familiar.',
                        'help' => 'At the end you\'ll get a personalised reflection and a free guided self-hypnosis audio.'],
                    ['key' => 'important', 'type' => 'info', 'label' => 'Important: This is a self-reflection tool, not a clinical diagnosis. Only a qualified healthcare professional can diagnose ADHD.',
                        'help' => 'Based on the DIVA 2.0 (Kooij & Francken, DIVA Foundation, 2010).'],
                ]],
                $q('q1_careless', 'Q1. Do you make careless mistakes or skip past details — even when you genuinely care about the work?', $a,
                    ['Focus & Attention', 'First, let\'s look at how your attention behaves day to day.']),
                $q('q2_sustain', 'Q2. Do you struggle to stay focused on tasks — unless they\'re really interesting?', $a, ['Focus & Attention', '']),
                $q('q3_listening', 'Q3. Do people often feel like you\'re not listening, even when you are?', $a, ['Focus & Attention', '']),
                $q('q4_finish', 'Q4. Do you start things with energy — and then struggle to finish them?', $a,
                    ['Tasks & Follow-through', 'Now let\'s look at how you handle tasks once they\'re in motion.']),
                $q('q5_organise', 'Q5. Is organising and planning genuinely hard for you — even when you want it to be easy?', $a, ['Tasks & Follow-through', '']),
                $q('q6_effort', 'Q6. Do you avoid or dread tasks that need long stretches of focus?', $a, ['Tasks & Follow-through', '']),
                $q('q7_lose', 'Q7. Do you lose or misplace things often — keys, phone, wallet, important documents?', $a,
                    ['Memory & Distraction', 'Memory and outside noise — how do they treat you?']),
                $q('q8_distract', 'Q8. Are you easily pulled off-task by sounds, movement, or other people\'s conversations?', $a, ['Memory & Distraction', '']),
                $q('q9_forget', 'Q9. Are you forgetful about everyday things — appointments, replies, errands?', $a, ['Memory & Distraction', '']),
                $q('q10_fidget', 'Q10. Do you fidget, bounce your legs, fiddle with things — without realising you\'re doing it?', $h,
                    ['Restlessness', 'Now let\'s look at how restlessness shows up in your body and your day.']),
                $q('q11_seated', 'Q11. Do you find it hard to sit still when you\'re \'supposed\' to — in meetings, at meals, on long flights?', $h, ['Restlessness', '']),
                $q('q12_inner', 'Q12. Do you often feel restless or agitated inside, even when nothing\'s wrong?', $h, ['Restlessness', '']),
                $q('q13_quiet', 'Q13. Do you find it hard to do quiet activities — to slow your volume or your energy in social settings?', $h,
                    ['Energy & Volume', 'How does your energy and voice show up around other people?']),
                $q('q14_motor', 'Q14. Do you feel constantly \'on\' — like there\'s a motor running you can\'t switch off?', $h, ['Energy & Volume', '']),
                $q('q15_talk', 'Q15. Do you talk a lot — sometimes more than you mean to?', $h, ['Energy & Volume', '']),
                $q('q16_blurt', 'Q16. Do you answer or react before someone has finished speaking?', $h,
                    ['Impulsivity', 'Finally, how quickly you act, speak, or decide.']),
                $q('q17_wait', 'Q17. Is waiting genuinely difficult for you — queues, traffic, slow conversations?', $h, ['Impulsivity', '']),
                $q('q18_interrupt', 'Q18. Do you interrupt or jump into other people\'s activities without meaning to?', $h, ['Impulsivity', '']),
                ['title' => 'Where it shows up', 'fields' => [
                    ['key' => 'impact_areas', 'type' => 'checkbox', 'label' => 'Where in your life do these patterns cause you difficulty?', 'options' => [
                        ['value' => 'work', 'label' => 'Work or studies', 'scores' => ['impact' => 1]],
                        ['value' => 'family', 'label' => 'Relationships or family life', 'scores' => ['impact' => 1]],
                        ['value' => 'social', 'label' => 'Friendships and social contact', 'scores' => ['impact' => 1]],
                        ['value' => 'leisure', 'label' => 'Free time and hobbies', 'scores' => ['impact' => 1]],
                        ['value' => 'self', 'label' => 'Self-confidence and self-image', 'scores' => ['impact' => 1]],
                        ['value' => 'money', 'label' => 'Money', 'scores' => ['impact' => 1]],
                        ['value' => 'driving', 'label' => 'Driving or accidents', 'scores' => ['impact' => 1]],
                        ['value' => 'none', 'label' => 'None of these — it\'s mostly fine'],
                    ]],
                ]],
                ['title' => 'When it started', 'fields' => [
                    ['key' => 'onset', 'type' => 'radio', 'label' => 'Thinking back — have these patterns been with you for most of your life?', 'required' => true, 'options' => [
                        ['value' => 'childhood', 'label' => 'Yes, as far back as I can remember (childhood)', 'scores' => ['onset' => 1]],
                        ['value' => 'mostly', 'label' => 'Mostly yes — they were there but milder when I was young', 'scores' => ['onset' => 1]],
                        ['value' => 'later', 'label' => 'No — these started later in life', 'scores' => ['onset' => 2]],
                        ['value' => 'unsure', 'label' => 'I\'m honestly not sure', 'scores' => ['onset' => 3]],
                    ]],
                ]],
                ['title' => 'Where should I send your reflection?', 'fields' => [
                    ['key' => 'send_intro', 'type' => 'info', 'label' => 'Your results are personal — I\'ll send them only to you.'],
                    ['key' => 'first_name', 'type' => 'text', 'label' => 'First Name', 'required' => true, 'prefill' => 'first_name'],
                    self::emailField(),
                    ['key' => 'age_range', 'type' => 'radio', 'label' => 'Age range', 'options' => [
                        ['value' => '18_24', 'label' => '18–24'], ['value' => '25_34', 'label' => '25–34'], ['value' => '35_44', 'label' => '35–44'],
                        ['value' => '45_54', 'label' => '45–54'], ['value' => '55_64', 'label' => '55–64'], ['value' => '65_plus', 'label' => '65+']]],
                    ['key' => 'gender', 'type' => 'radio', 'label' => 'Gender (optional — ADHD presents differently across genders)', 'options' => [
                        ['value' => 'female', 'label' => 'Female'], ['value' => 'male', 'label' => 'Male'], ['value' => 'nonbinary', 'label' => 'Non-binary'],
                        ['value' => 'nosay', 'label' => 'Prefer not to say']]],
                    ['key' => 'consent', 'type' => 'checkbox', 'label' => 'Consent', 'options' => [
                        ['value' => 'yes', 'label' => 'I\'d like to receive my results and helpful follow-up emails. I can unsubscribe any time.']]],
                ]],
            ],
            'scoring' => ['show_score' => false, 'email' => true,
                'totals' => [
                    ['key' => 'inattention', 'label' => 'Inattention indicators'],
                    ['key' => 'hyperactivity', 'label' => 'Hyperactivity / Impulsivity indicators'],
                    ['key' => 'often_inattention', 'label' => 'Inattention marked often or very often'],
                    ['key' => 'often_hyperactivity', 'label' => 'Hyperactivity / impulsivity marked often or very often'],
                    ['key' => 'impact', 'label' => 'Areas of life affected'],
                    ['key' => 'onset', 'label' => 'When it started'],
                ],
                'results' => [
                    ['section' => 'scores', 'always' => true, 'title' => 'Your two scores', 'text' => "Inattention indicators: {score:inattention} / {max:inattention}\n"
                        ."Hyperactivity / Impulsivity indicators: {score:hyperactivity} / {max:hyperactivity}\n\n"
                        .'Indicators marked “Often” or “Very often”: {score:often_inattention} of 9 for inattention; {score:often_hyperactivity} of 9 for hyperactivity/impulsivity.'
                        ."\n\nThis isn't a diagnosis — only a clinician can give you one. It's a structured way to take your own experience seriously."],
                    // Six or more of nine marked often or very often in a domain is the DIVA threshold; four or five is the middle band.
                    ['section' => 'meaning', 'when' => [['total' => 'often_inattention', 'min' => 6], ['total' => 'often_hyperactivity', 'min' => 6]],
                        'title' => 'Combined-type indicators', 'text' => self::ADHD_TEXT['combined']],
                    ['section' => 'meaning', 'when' => [['total' => 'often_inattention', 'min' => 6]], 'title' => 'Predominantly inattentive indicators', 'text' => self::ADHD_TEXT['inattentive']],
                    ['section' => 'meaning', 'when' => [['total' => 'often_hyperactivity', 'min' => 6]], 'title' => 'Predominantly hyperactive / impulsive indicators', 'text' => self::ADHD_TEXT['hyperactive']],
                    ['section' => 'meaning', 'when' => [['total' => 'often_inattention', 'min' => 4]], 'title' => 'Sub-threshold — in the middle band', 'text' => self::ADHD_TEXT['sub']],
                    ['section' => 'meaning', 'when' => [['total' => 'often_hyperactivity', 'min' => 4]], 'title' => 'Sub-threshold — in the middle band', 'text' => self::ADHD_TEXT['sub']],
                    ['section' => 'meaning', 'always' => true, 'title' => 'Few ADHD-style indicators today', 'text' => self::ADHD_TEXT['low']],
                    ['section' => 'onset', 'when' => [['total' => 'onset', 'min' => 1, 'max' => 1]], 'title' => 'When did this start?',
                        'text' => 'You said these patterns have been with you for most of your life. That’s consistent with the ADHD picture — it’s a lifelong condition that starts in childhood, even if no one named it back then.'],
                    ['section' => 'onset', 'when' => [['total' => 'onset', 'min' => 2, 'max' => 2]], 'title' => 'When did this start?',
                        'text' => 'You said these patterns started later in life. ADHD itself is lifelong, so a later onset usually points to something else: burnout, hormonal change, stress, sleep, or trauma. The reflection still matters; the cause may not be ADHD.'],
                    ['section' => 'onset', 'when' => [['total' => 'onset', 'min' => 3]], 'title' => 'When did this start?',
                        'text' => 'Completely fair. Most adults can’t easily place the start of their own patterns. If you have access to family who knew you young, they might help fill in the picture.'],
                    ['section' => 'impact', 'when' => [['total' => 'impact', 'min' => 1]], 'title' => 'Where this shows up in your life',
                        'text' => 'When ADHD-style traits show up in two or more areas of life — and you described some — they cross the line from “quirk” to “worth taking seriously”. That doesn\'t mean diagnosis; it means the cost is real, and finding something that helps is worth the effort.'],
                    ['section' => 'audio', 'always' => true, 'title' => 'Your free 20-minute self-hypnosis audio: “The Quiet Inside”',
                        'text' => "A guided audio I made for people whose minds don’t switch off. Designed to give your nervous system a real rest — the kind that doesn’t require you to “just relax.”\n\n"
                            ."MARTIN: put the link to the audio here.\n\n"
                            ."When you’re ready for the next step, the Spiritual Hypnosis Intensive goes deeper — a 90-minute session designed to work directly with the patterns underneath ADHD-style overwhelm.\n\n"
                            .'Tell me about the Intensive: https://martinpavion.com/spiritual-hypnosis-immersion/'],
                    ['section' => 'small_print', 'always' => true, 'title' => 'About this reflection',
                        'text' => 'This reflection is adapted from the DIVA 2.0 (Diagnostic Interview for ADHD in Adults; Kooij & Francken, DIVA Foundation, 2010) for self-reflection only. It is not a diagnostic instrument and does not replace professional assessment. If you’re in crisis, please contact your GP, the Samaritans (116 123 in the UK), or your local emergency service.'],
                ],
            ],
        ];
    }

    private const ADHD_TEXT = [
        'combined' => "Your reflection shows clear patterns in both how your attention behaves and how your body and impulses move through the day. In clinical language this maps to the “combined-type” picture of ADHD — more usefully, it means your mind is asking a lot of you in two directions at once.\n\nYou probably know what it feels like to be wired and exhausted at the same time. To start things with brilliant momentum and lose the thread halfway. To want quiet and feel unable to find it.\n\nThe first useful thing isn't fixing anything. It's understanding the shape of how your nervous system works.",
        'inattentive' => "Your reflection shows the patterns of a mind that quietly slips its moorings — that loses the thread, misplaces things, finishes the conversation in your head twenty minutes after it ended. In clinical language this maps to the “predominantly inattentive” picture of ADHD. Often missed in adults — especially women — because it doesn't look like the stereotype.\n\nYou may have spent years suspecting you were “lazy” or “scattered” while the truth is that you've been working harder than most just to look ordinary.",
        'hyperactive' => "Your reflection shows the patterns of a mind that won't switch off — restlessness, impatience, the constant background sense that you should be doing the next thing. In clinical language this maps to the “predominantly hyperactive/impulsive” picture of ADHD.\n\nThe hyperactivity doesn't always look like a child climbing the curtains. In adults it shows up as inner restlessness, talking too much, jumping in, starting things on impulse, struggling to truly rest.",
        'sub' => "Your reflection shows some ADHD-style patterns, but not at the threshold a clinician would call “clear.” You're somewhere in the middle.\n\nThat doesn't mean nothing's going on. You may be compensating well; experiencing ADHD-style symptoms for other reasons (burnout, hormonal shifts, long-term stress, sleep debt, anxiety, trauma); or have genuine traits that fit a broad picture rather than the strict diagnostic one. All worth taking seriously.",
        'low' => "Your reflection shows few of the ADHD-style patterns in the questions you just answered.\n\nIf you took this because someone close to you might have ADHD, you've probably already started developing the patience and curiosity it asks for — and that matters more than you know. If you took this because you wondered about yourself: the picture you described doesn't look like clinical ADHD. The audio below may still be useful for the everyday noise of a busy life.",
    ];

    /** "What's your #1 subconscious block?": seven questions, each answer pointing to one of three blocks; the highest wins. */
    public static function blocks(): array
    {
        $q = fn (string $key, string $label, array $answers) => ['title' => 'Your #1 subconscious block', 'fields' => [
            ['key' => $key, 'type' => 'radio', 'label' => $label, 'required' => true, 'options' => array_map(fn ($block, $text) => [
                'value' => $block, 'label' => $text, 'scores' => [$block => 1]], array_keys($answers), $answers)],
        ]];

        return [
            'headline' => 'What\'s your #1 subconscious block?',
            'intro' => 'Take this 90-second self-assessment to identify what’s holding you back, and get a free self-hypnosis track designed to help you.',
            'thank_you' => 'Thank you for taking the self-assessment.',
            'steps' => [
                ['title' => 'Why are you still stuck?', 'fields' => [
                    ['key' => 'why', 'type' => 'info', 'label' => 'Why are you still stuck, even though you’re working harder than everyone else?',
                        'help' => 'You’ve read the books and set the goals, yet something invisible keeps pulling you back. It’s not laziness — it’s a conflict between your conscious ambition and your subconscious programming.'],
                    ['key' => 'how', 'type' => 'info', 'label' => 'In less than 60 seconds, this assessment will identify exactly which of the three primary blocks is running your life: The Perfectionist, The Martyr, or The Imposter.',
                        'help' => 'Stop guessing. Discover your specific block and receive a free self-hypnosis MP3 tailored to release it.'],
                ]],
                $q('opportunity', '1. When you are offered a significant new opportunity, what is your immediate gut reaction?', [
                    'perfectionist' => 'I need to research exactly how to execute this perfectly before I can say yes.',
                    'martyr' => 'I can\'t possibly take this on; I\'m already carrying everyone else\'s load.',
                    'imposter' => 'They\'ve made a mistake. I\'m not actually qualified for this.']),
                $q('finished_project', '2. You’ve just finished a major project. How do you honestly feel about it?', [
                    'perfectionist' => 'It’s okay, but I can list five things that should have been done better.',
                    'imposter' => 'I got away with it this time, but sooner or later they’ll realise I’m winging it.',
                    'martyr' => 'I’m exhausted because I ended up picking up the slack for everyone else.']),
                $q('saying_yes', '3. What is the primary reason you say "yes" to things you don\'t actually want to do?', [
                    'perfectionist' => 'Control. If I don\'t do it myself, it won\'t be done to the right standard.',
                    'imposter' => 'Fear. If I say no, they’ll think I’m not capable or committed.',
                    'martyr' => 'Guilt. If I don\'t do it, nobody else will (or they\'ll suffer).']),
                $q('inner_critic', '4. What does your inner critic whisper to you most often?', [
                    'imposter' => '"Who do you think you are?"',
                    'martyr' => '"Nobody appreciates how much you sacrifice."',
                    'perfectionist' => '"It’s not good enough yet."']),
                $q('procrastinate', '5. When you procrastinate, what is usually the real reason?', [
                    'perfectionist' => 'I’m waiting until I have the perfect plan, time, or resources to start.',
                    'martyr' => 'I’m too busy putting out other people’s fires to focus on my own goals.',
                    'imposter' => 'I’m secretly afraid that if I start, I’ll expose my lack of ability.']),
                $q('mistake', '6. When you make a mistake, what is the immediate emotional fallout?', [
                    'martyr' => 'Resentment. This only happened because I’m so overstretched helping everyone else.',
                    'imposter' => 'Panic. This is the proof they needed that I’m a fraud.',
                    'perfectionist' => 'Shame. I should have known better or worked harder.']),
                $q('magic_wand', '7. If you could wave a magic wand, what would you give yourself right now?', [
                    'perfectionist' => 'Peace. To finally turn off the constant pressure to improve.',
                    'imposter' => 'Certainty. To know for sure that I actually belong here and I\'m not just lucky.',
                    'martyr' => 'Appreciation. For someone to finally take care of me for once.']),
                ['title' => 'Where should I send your free MP3?', 'fields' => [
                    ['key' => 'first_name', 'type' => 'text', 'label' => 'First Name', 'required' => true, 'prefill' => 'first_name'],
                    ['key' => 'last_name', 'type' => 'text', 'label' => 'Last Name', 'prefill' => 'last_name'],
                    self::emailField(),
                    ['key' => 'consent', 'type' => 'checkbox', 'label' => 'Consent', 'options' => [
                        ['value' => 'yes', 'label' => 'I\'d like to receive helpful follow-up emails. I can unsubscribe any time.']]],
                ]],
            ],
            'scoring' => ['show_score' => false, 'email' => true,
                'totals' => [['key' => 'perfectionist', 'label' => 'The Perfectionist'], ['key' => 'martyr', 'label' => 'The Martyr'], ['key' => 'imposter', 'label' => 'The Imposter']],
                'results' => [
                    ['section' => 'block', 'highest' => 'perfectionist', 'title' => 'Your #1 block: The Perfectionist',
                        'text' => "DRAFT for Martin to rewrite. You chose the Perfectionist's answer {score:perfectionist} times out of 7.\n\nNothing you do ever feels finished. You hold back until the plan, the time and the resources are perfect, and when something is done you can still list five things that should have been better. Underneath it is a belief that being good enough is not safe.\n\nMARTIN: put the link to the Perfectionist MP3 here."],
                    ['section' => 'block', 'highest' => 'martyr', 'title' => 'Your #1 block: The Martyr',
                        'text' => "DRAFT for Martin to rewrite. You chose the Martyr's answer {score:martyr} times out of 7.\n\nYou carry everyone else's load and put your own goals last. You say yes out of guilt, end up exhausted, and quietly wish someone would take care of you for once. Underneath it is a belief that your worth comes from what you give.\n\nMARTIN: put the link to the Martyr MP3 here."],
                    ['section' => 'block', 'highest' => 'imposter', 'title' => 'Your #1 block: The Imposter',
                        'text' => "DRAFT for Martin to rewrite. You chose the Imposter's answer {score:imposter} times out of 7.\n\nHowever much you achieve, part of you waits to be found out. New opportunities feel like a mistake, success feels like luck, and a slip feels like proof. Underneath it is a belief that you do not truly belong.\n\nMARTIN: put the link to the Imposter MP3 here."],
                ],
            ],
        ];
    }

    /** The email question shared by both quizzes. */
    private static function emailField(): array
    {
        return FormTemplates::emailField('Email', 'Your results are shown straight away and emailed to you with a private link.');
    }
}
