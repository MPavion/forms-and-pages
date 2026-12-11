<?php

namespace App\Services\Forms;

/** Ready-made forms, lifted from Martin's Leads. New forms start from one of these. */
class FormTemplates
{
    public const LIST = ['utility_bills' => 'Utility bills comparison (Cut My Utility Bills)', 'enquiry' => 'Simple enquiry',
        'self_assessment' => 'Self-assessment with scored results',
        'adhd_reflection' => 'ADHD self-assessment (martinpavion.com)', 'blocks_to_success' => 'Blocks to Success quiz (martinpavion.com)'];

    public static function get(string $key): array
    {
        return match ($key) {
            'utility_bills' => self::utilityBills(),
            'self_assessment' => self::selfAssessment(),
            'adhd_reflection' => MartinPavionQuizzes::adhd(),
            'blocks_to_success' => MartinPavionQuizzes::blocks(),
            default => self::enquiry(),
        };
    }

    /** Picks a template from the campaign's words when there is no AI. */
    public static function guess(string $text): string
    {
        return preg_match('/\b(utilit\w*|energy|electric\w*|gas|water|waste|broadband|telecom\w*|bills?)\b/i', $text) ? 'utility_bills' : 'enquiry';
    }

    public static function companySteps(): array
    {
        return ['title' => 'Find your business', 'fields' => [
            ['key' => 'company', 'type' => 'company_search', 'label' => 'Your business name', 'prefill' => 'company_name',
                'help' => 'Start typing and pick your business from the list.'],
            ['key' => 'manual_entry', 'type' => 'checkbox', 'label' => 'Can\'t find it?', 'options' => [['value' => 'yes', 'label' => 'Enter my business details manually']]],
            ['key' => 'company_name_manual', 'type' => 'text', 'label' => 'Business name', 'required' => true, 'visible_if' => ['field' => 'manual_entry', 'contains' => 'yes']],
            ['key' => 'building', 'type' => 'text', 'label' => 'Building number or name', 'required' => true, 'prefill' => 'building'],
            ['key' => 'site_postcode', 'type' => 'uk_postcode', 'label' => 'Site postcode', 'required' => true, 'prefill' => 'site_postcode',
                'help' => 'Filled in when you pick your business. Change it if you operate from a different site to your registered office.'],
        ]];
    }

    public static function contactStep(string $why = 'We will use these to send your quotes and keep you updated.', bool $withEmail = true): array
    {
        return ['title' => 'Your contact details', 'fields' => array_values(array_filter([
            ['key' => 'contact_intro', 'type' => 'info', 'label' => $why],
            ['key' => 'first_name', 'type' => 'text', 'label' => 'First name', 'required' => true, 'prefill' => 'first_name'],
            ['key' => 'last_name', 'type' => 'text', 'label' => 'Last name', 'required' => true, 'prefill' => 'last_name'],
            $withEmail ? self::emailField() : null,
            ['key' => 'mobile', 'type' => 'uk_mobile', 'label' => 'Mobile number', 'required' => true, 'prefill' => 'mobile'],
        ]))];
    }

    /** The email question. On the utility form it comes first, so an unfinished form can still be followed up. */
    public static function emailField(?string $label = null, ?string $help = null): array
    {
        return array_filter(['key' => 'email', 'type' => 'email', 'label' => $label ?? 'Email', 'required' => true, 'prefill' => 'email', 'help' => $help]);
    }

    private static function utilityBills(): array
    {
        return [
            'headline' => 'Compare your business utility costs',
            'intro' => 'Tell us what you would like us to look at. It takes about two minutes.',
            'thank_you' => 'Thank you. We have everything we need to start on your comparison and will be in touch shortly.',
            'steps' => [
                ['title' => 'What would you like to compare?', 'fields' => [
                    ['key' => 'services', 'type' => 'choice_images', 'label' => 'Select all that apply', 'required' => true, 'default' => ['full_service'],
                        'help' => 'You can upload your current bills at the end. Even one or two helps us get the best figures, and you can send the rest later.',
                        'options' => [
                            ['value' => 'full_service', 'label' => 'Full service: compare everything', 'icon' => 'full'],
                            ['value' => 'broadband', 'label' => 'Broadband', 'icon' => 'broadband'],
                            ['value' => 'electric', 'label' => 'Electric', 'icon' => 'electricity'],
                            ['value' => 'gas', 'label' => 'Gas', 'icon' => 'gas'],
                            ['value' => 'insurance', 'label' => 'Insurance', 'icon' => 'insurance'],
                            ['value' => 'phone', 'label' => 'Phone', 'icon' => 'telecoms'],
                            ['value' => 'waste', 'label' => 'Waste management', 'icon' => 'waste'],
                        ]],
                    // Asked first so a form left part way can still be followed up by email (Martin, 2026-12-01).
                    self::emailField('Where should we send your quotes?',
                        'Your answers save as you go. If you stop part way, we will email you a link to pick up where you left off.'),
                ]],
                self::companySteps(),
                self::contactStep('So our specialists know who they are dealing with.', withEmail: false),
                ['title' => 'Your bills', 'fields' => [
                    ['key' => 'bills_status', 'type' => 'radio', 'label' => 'Do you have existing utility bills?', 'required' => true, 'options' => [
                        ['value' => 'has_bills', 'label' => 'Yes, I have bills to upload'],
                        ['value' => 'new_business', 'label' => 'No, we are a new business or have just moved in'],
                    ]],
                    ['key' => 'bills', 'type' => 'file', 'label' => 'Upload your utility bills', 'visible_if' => ['field' => 'bills_status', 'equals' => 'has_bills'],
                        'help' => 'One or two recent bills is enough (PDF or photo, up to 3 files). No bills to hand? Just submit and we will send you a secure upload link. '
                            .'Your bills are 100% confidential: they are only shared with suppliers to get your quotes, then permanently deleted.'],
                    ['key' => 'move_in_documents', 'type' => 'file', 'label' => 'Upload a move-in document', 'visible_if' => ['field' => 'bills_status', 'equals' => 'new_business'],
                        'help' => 'A change of tenancy form, lease or rental agreement, or a letter confirming you occupy the premises (PDF or photo, up to 3 files).'],
                ]],
            ],
        ];
    }

    private static function enquiry(): array
    {
        return [
            'headline' => 'Tell us a little about your business',
            'intro' => 'A few quick questions so we can help.',
            'thank_you' => 'Thank you. We will be in touch shortly.',
            'steps' => [
                self::companySteps(),
                self::contactStep('So we can get back to you.'),
                ['title' => 'Anything else?', 'fields' => [
                    ['key' => 'notes', 'type' => 'textarea', 'label' => 'Anything we should know?'],
                ]],
            ],
        ];
    }

    /**
     * A scored self-assessment: statements answered on the same scale, a total, and a result for each score band,
     * shown on screen and emailed with a private link. Claude replaces the statements and results for each real one.
     */
    private static function selfAssessment(): array
    {
        $scale = [['value' => 'never', 'label' => 'Never', 'score' => 0], ['value' => 'sometimes', 'label' => 'Sometimes', 'score' => 1],
            ['value' => 'often', 'label' => 'Often', 'score' => 2], ['value' => 'very_often', 'label' => 'Very often', 'score' => 3]];

        return [
            'headline' => 'Self-assessment',
            'intro' => 'Answer honestly; there are no right or wrong answers. It takes about two minutes, and your answers are confidential.',
            'thank_you' => 'Thank you for taking the self-assessment.',
            'steps' => [
                ['title' => 'How often do these apply to you?', 'fields' => [
                    ['key' => 'statements', 'type' => 'grid', 'label' => 'Over the last six months…', 'required' => true, 'options' => $scale, 'rows' => [
                        ['value' => 'statement_1', 'label' => 'First statement'],
                        ['value' => 'statement_2', 'label' => 'Second statement'],
                        ['value' => 'statement_3', 'label' => 'Third statement'],
                    ]],
                ]],
                ['title' => 'Where should we send your results?', 'fields' => [
                    ['key' => 'first_name', 'type' => 'text', 'label' => 'First name', 'required' => true, 'prefill' => 'first_name'],
                    self::emailField('Email', 'Your results are shown on the next page and emailed to you with a private link.'),
                    ['key' => 'consent', 'type' => 'checkbox', 'label' => 'Agreement', 'required' => true,
                        'options' => [['value' => 'yes', 'label' => 'I agree to receive my results and related resources by email.']]],
                ]],
            ],
            'scoring' => ['show_score' => true, 'email' => true, 'results' => [
                ['min' => 0, 'max' => 3, 'title' => 'Low', 'text' => 'You scored {score} out of {max}.'],
                ['min' => 4, 'max' => 6, 'title' => 'Moderate', 'text' => 'You scored {score} out of {max}.'],
                ['min' => 7, 'max' => 9, 'title' => 'High', 'text' => 'You scored {score} out of {max}.'],
            ]],
        ];
    }
}
