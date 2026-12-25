<?php

namespace App\Services\Pages;

/**
 * Starting points for the page types Martin approved on 2026-12-18. The section order follows his brain's
 * marketing-build-landing-page skill. Anything only he can say is an "[ADD: ...]" note, and a page with a note
 * left in it can't be published, so nothing made up ever goes live.
 */
class PageTemplates
{
    /** @return array<string, array{label: string, help: string}> */
    public static function options(): array
    {
        return [
            'quiz' => ['label' => 'Quiz or self-assessment', 'help' => 'Introduces a quiz and opens it on the page.'],
            'results' => ['label' => 'Results page', 'help' => 'What one result means and the next step. Make one per result.'],
            'lead_magnet' => ['label' => 'Free download', 'help' => 'A guide, audio or checklist in return for an email.'],
            'thank_you' => ['label' => 'Thank-you page', 'help' => 'After a form: the download and one next step. Hidden from Google.'],
            'clarity_call' => ['label' => 'Free clarity call', 'help' => 'Who it is for, what happens on the call, and your booking calendar.'],
        ];
    }

    /** @return array the page's cleaned content, with the chosen form in its form section */
    public static function make(string $key, ?string $form = null): array
    {
        $content = match ($key) {
            'quiz' => ['sections' => [
                ['type' => 'hero', 'title' => '[ADD: the question this quiz answers]', 'text' => '[ADD: one or two lines on why it matters to them]',
                    'button' => ['label' => 'Start the quiz', 'link' => 'form'], 'note' => '[ADD: how long it takes]. Your answers are private.'],
                ['type' => 'form', 'layout' => 'button', 'background' => 'tint', 'title' => 'Take the quiz', 'start' => 'Start the quiz'],
                ['type' => 'benefits', 'title' => 'What you will learn', 'items' => [['title' => '[ADD: first thing they find out]'], ['title' => '[ADD: second thing they find out]'], ['title' => '[ADD: third thing they find out]']]],
                ['type' => 'text', 'title' => 'Who it is for', 'text' => '[ADD: who will get the most from this quiz]'],
                ['type' => 'faq', 'title' => 'Questions people ask', 'items' => [
                    ['question' => 'How long does it take?', 'answer' => '[ADD: how long]'],
                    ['question' => 'What happens to my answers?', 'answer' => '[ADD: who sees them and how long they are kept]'],
                    ['question' => 'When do I get my result?', 'answer' => '[ADD: on the page straight away, by email, or both]']]],
                ['type' => 'cta', 'background' => 'tint', 'title' => 'Ready to find out?', 'button' => ['label' => 'Start the quiz', 'link' => 'form']],
                PageSchema::starter('note'),
            ]],
            'results' => ['seo' => ['hidden' => true], 'sections' => [
                ['type' => 'hero', 'layout' => 'top', 'title' => 'Your result: [ADD: the name of this result]', 'text' => '[ADD: this result in one or two lines]'],
                ['type' => 'text', 'title' => 'What this means', 'text' => '[ADD: what people with this result tend to notice, in everyday words]'],
                ['type' => 'benefits', 'background' => 'tint', 'title' => 'What can help', 'items' => [['title' => '[ADD: first suggestion]'], ['title' => '[ADD: second suggestion]'], ['title' => '[ADD: third suggestion]']]],
                ['type' => 'picture_text', 'title' => 'A good next step', 'text' => '[ADD: the one thing you recommend for this result, and why]'],
                ['type' => 'booking', 'background' => 'tint', 'title' => 'Talk it through with me', 'text' => 'Book a free clarity call and we can look at your result together.', 'label' => 'Book a free clarity call'],
                PageSchema::starter('note'),
            ]],
            'lead_magnet' => ['sections' => [
                ['type' => 'hero', 'title' => '[ADD: what they will be able to do after reading or listening]', 'text' => '[ADD: what it is, in one line, and that it is free]',
                    'button' => ['label' => 'Send it to me', 'link' => 'form']],
                ['type' => 'benefits', 'title' => 'What is inside', 'items' => [['title' => '[ADD: first thing inside]'], ['title' => '[ADD: second thing inside]'], ['title' => '[ADD: third thing inside]']]],
                ['type' => 'form', 'background' => 'tint', 'title' => 'Where shall I send it?'],
                ['type' => 'testimonials', 'title' => 'What people say', 'items' => PageSchema::starter('testimonials')['items']],
                ['type' => 'picture_text', 'layout' => 'right', 'title' => 'Who made this', 'text' => '[ADD: two or three lines about you]'],
            ]],
            'thank_you' => ['seo' => ['hidden' => true], 'sections' => [
                ['type' => 'hero', 'layout' => 'centre', 'title' => 'Thank you. It is on its way.', 'text' => 'Please check your email in the next few minutes. If you can\'t see it, look in your spam or junk folder.',
                    'button' => ['label' => 'Download it now', 'link' => '']],
                ['type' => 'steps', 'title' => 'What happens next', 'items' => [['title' => '[ADD: first thing to do]'], ['title' => '[ADD: second thing to do]']]],
                ['type' => 'booking', 'background' => 'tint', 'title' => 'Want to talk it through?', 'text' => 'Book a free clarity call. There is no obligation.', 'label' => 'Book a free clarity call'],
            ]],
            'clarity_call' => ['sections' => [
                ['type' => 'hero', 'title' => '[ADD: the change people come to you for]', 'text' => '[ADD: one or two lines on how a call helps with that]',
                    'button' => ['label' => 'Book a free clarity call', 'link' => 'booking'], 'note' => 'Free, [ADD: how long], with no obligation.'],
                ['type' => 'benefits', 'title' => 'This call is for you if', 'items' => [['title' => '[ADD: first situation you help with]'], ['title' => '[ADD: second situation you help with]'], ['title' => '[ADD: third situation you help with]']]],
                ['type' => 'steps', 'layout' => 'across', 'background' => 'tint', 'title' => 'What happens on the call', 'items' => [
                    ['title' => 'You tell me what is going on', 'text' => 'In your own words, as much or as little as you like.'],
                    ['title' => 'We look at what you want instead', 'text' => 'And what has been getting in the way.'],
                    ['title' => 'You decide what to do next', 'text' => 'If I think I can help, I will tell you how. If not, I will say so.']]],
                ['type' => 'testimonials', 'title' => 'What clients say', 'items' => PageSchema::starter('testimonials')['items']],
                ['type' => 'faq', 'title' => 'Questions people ask', 'items' => [
                    ['question' => 'Is it really free?', 'answer' => 'Yes. You do not need to give any payment details.'],
                    ['question' => 'How does the call take place?', 'answer' => '[ADD: phone, video or in person]'],
                    ['question' => 'What if I need to change the time?', 'answer' => '[ADD: how they can move or cancel it]']]],
                ['type' => 'booking', 'background' => 'tint', 'title' => 'Choose a time that suits you', 'label' => 'Book a free clarity call'],
                PageSchema::starter('note'),
            ]],
            default => ['sections' => [PageSchema::starter('hero')]],
        };
        foreach ($content['sections'] as &$s) {
            if ($s['type'] === 'form' && $form) {
                $s['form'] = $form;
            }
        }

        return PageSchema::clean($content);
    }
}
