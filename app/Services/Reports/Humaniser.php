<?php

namespace App\Services\Reports;

/**
 * Checks each AI-written follow-up email before it is kept, copied from the Humaniser in Martin's Leads (his own code):
 * safe fixes are always made (no dashes as punctuation, no exclamation marks or emoji, British spelling, contractions,
 * no "hope this finds you well"), then a spam score and an "AI-sounding" score are worked out so Martin can see
 * which emails to look at before approving. It never calls an AI itself.
 */
class Humaniser
{
    public const MAX_WORDS = 350;

    private const SPAM_WORDS = [
        'free!', '100% free', 'act now', 'urgent', 'limited time', 'risk-free', 'risk free', 'guarantee', 'guaranteed', 'no obligation',
        'click here', 'click below', 'winner', 'congratulations', 'cash', 'earn money', 'make money', 'double your', 'best price',
        'lowest price', 'special promotion', 'exclusive deal', 'once in a lifetime', 'amazing', 'incredible', 'unbelievable', 'miracle',
        'dear friend', 'buy now', 'order now', 'call now', 'apply now', 'sign up free', 'no cost', 'this is not spam', 'cheap', 'bargain',
        'discount', 'save big', 'instant',
    ];

    private const AI_PHRASES = [
        'i hope this email finds you well', 'i hope this finds you well', 'i hope you are well', 'i hope you\'re doing well',
        'i wanted to reach out', 'reaching out to', 'i am writing to', 'delve', 'leverage', 'seamless', 'seamlessly', 'game-changer',
        'game changer', 'in today\'s fast-paced', 'ever-evolving', 'landscape', 'elevate', 'unlock the', 'unlock your', 'robust',
        'navigate the', 'furthermore', 'moreover', 'additionally', 'cutting-edge', 'synergy', 'empower', 'paradigm',
        'take it to the next level', 'look no further', 'rest assured', 'it\'s worth noting', 'don\'t hesitate to', 'i trust this',
        'kindly', 'esteemed', 'pivotal', 'foster', 'transformative', 'embark', 'journey of self-discovery', 'tapestry', 'testament to',
        'at the end of the day', 'circle back', 'touch base',
    ];

    private const ACRONYMS = ['UK', 'ADHD', 'GP', 'NHS', 'PDF', 'OK', 'AM', 'PM', 'CEO', 'HR', 'IT', 'FAQ', 'TV'];

    private const UK = ['organization' => 'organisation', 'organizations' => 'organisations', 'optimize' => 'optimise', 'analyze' => 'analyse',
        'color' => 'colour', 'colors' => 'colours', 'center' => 'centre', 'favorite' => 'favourite', 'realize' => 'realise', 'realized' => 'realised',
        'personalized' => 'personalised', 'prioritize' => 'prioritise', 'recognize' => 'recognise', 'behavior' => 'behaviour', 'behaviors' => 'behaviours',
        'utilize' => 'use', 'utilise' => 'use', 'mom' => 'mum', 'practicing' => 'practising'];

    private const CONTRACTIONS = ['I am' => "I'm", 'do not' => "don't", 'does not' => "doesn't", 'we are' => "we're", 'it is' => "it's",
        'you are' => "you're", 'cannot' => "can't", 'will not' => "won't", 'that is' => "that's", 'I would' => "I'd", 'I will' => "I'll",
        'there is' => "there's", 'is not' => "isn't", 'are not' => "aren't", 'have not' => "haven't"];

    /** @return array{subject: string, body: string, spam: int, ai: int, notes: string} */
    public function polish(string $subject, string $body): array
    {
        $subject = $this->fix($subject, true);
        $body = $this->fix($body);

        return ['subject' => $subject, 'body' => $body] + $this->score($subject, $body);
    }

    /** Simple fixes that are always safe. */
    public function fix(string $text, bool $subject = false): string
    {
        $text = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $text);
        $text = preg_replace('/\s*[—–]\s*/u', ', ', $text);
        $text = preg_replace('/([a-z]) - ([a-z])/u', '$1, $2', $text);
        $text = preg_replace('/!+/', $subject ? '' : '.', $text);
        $text = preg_replace('/\?{2,}/', '?', $text);
        $text = preg_replace('/\.{2,}(?!\.)/', '.', str_replace('…', '.', $text));
        $text = preg_replace('/^[^\n.]*\bhope (this|the|my) (email|message|note)? ?finds you well[^\n.]*[.,]?\s*/im', '', $text);
        $text = preg_replace('/^\s*I hope you(\'re| are) (doing )?well[.,]?\s*/im', '', $text);
        foreach (self::UK as $us => $uk) {
            $text = preg_replace_callback('/\b'.$us.'\b/i', fn ($m) => ctype_upper($m[0][0]) ? ucfirst($uk) : $uk, $text);
        }
        foreach (self::CONTRACTIONS as $long => $short) {
            $text = preg_replace_callback('/\b'.preg_quote($long, '/').'\b/i', fn ($m) => ctype_upper($m[0][0]) ? ucfirst($short) : $short, $text);
        }
        $text = preg_replace('/,\s*,/', ',', $text);
        $text = preg_replace('/[ \t]{2,}/', ' ', $text);

        return trim($text);
    }

    /** @return array{spam: int, ai: int, notes: string} */
    public function score(string $subject, string $body): array
    {
        $all = trim($subject."\n".$body);
        $lower = mb_strtolower($all);
        $spam = 0;
        $ai = 0;
        $notes = [];

        if ($words = array_values(array_filter(self::SPAM_WORDS, fn ($w) => str_contains($lower, $w)))) {
            $spam += 12 * count($words);
            $notes[] = 'spam words: '.implode(', ', $words);
        }
        preg_match_all('/\b[A-Z]{3,}\b/', $all, $caps);
        if ($caps = array_diff($caps[0], self::ACRONYMS)) {
            $spam += 8 * count($caps);
            $notes[] = 'capitals: '.implode(', ', array_slice($caps, 0, 4));
        }
        preg_match_all('#\bhttps?://[^\s<>()]+#i', $body, $links);
        if (count($links[0]) > 2) {
            $spam += 10 * (count($links[0]) - 2);
            $notes[] = 'several links';
        }
        $count = str_word_count(strip_tags($body));
        if ($count > self::MAX_WORDS) {
            $spam += min(30, intdiv($count - self::MAX_WORDS, 5));
            $notes[] = "long ({$count} words)";
        }
        if ($phrases = array_values(array_filter(self::AI_PHRASES, fn ($p) => preg_match('/\b'.preg_quote($p, '/').'\b/u', $lower)))) {
            $ai += 12 * count($phrases);
            $notes[] = 'stock phrases: '.implode(', ', $phrases);
        }
        if ($n = preg_match_all('/\b\w+, \w+(?: \w+)?, and \w+/u', $body)) {
            $ai += 8 * $n;
            $notes[] = 'lists of three';
        }
        $sentences = array_values(array_filter(array_map(fn ($s) => str_word_count($s), preg_split('/(?<=[.?])\s+/', $body))));
        if (count($sentences) >= 4) {
            $mean = array_sum($sentences) / count($sentences);
            $sd = sqrt(array_sum(array_map(fn ($n) => ($n - $mean) ** 2, $sentences)) / count($sentences));
            if ($sd < 3) {
                $ai += 10;
                $notes[] = 'every sentence the same length';
            }
        }

        return ['spam' => min(100, $spam), 'ai' => min(100, $ai), 'notes' => implode('; ', $notes)];
    }
}
