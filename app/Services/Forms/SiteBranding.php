<?php

namespace App\Services\Forms;

use App\Models\Site;
use App\Services\Reports\BrainClient;
use Throwable;

/**
 * Reads a website's branding (colour, logo, fonts, style) from its brand item in Martin's brain.
 * Brand items are written for people, so this looks for the usual places: the button or call-to-action
 * colour, the headline and body fonts, a logo address. Lines such as "forms-colour: #3C2F2F" in the item
 * win over anything guessed. Values typed on the website in the admin always win over the brain.
 */
class SiteBranding
{
    public function __construct(private readonly BrainClient $brain) {}

    /** Fetches the website's brand item and keeps what it found. Returns false (with brain_error set) when it could not. */
    public function refresh(Site $site): bool
    {
        if (! $site->brain_item_id) {
            return false;
        }
        try {
            $brand = self::parse($this->brain->item((int) $site->brain_item_id)['text']);
            $site->forceFill(['brain_brand' => $brand ?: null, 'brain_synced_at' => now(),
                'brain_error' => $brand ? null : 'No colour, fonts or logo found in that brain item.'])->save();

            return (bool) $brand;
        } catch (Throwable $e) {
            $site->forceFill(['brain_error' => mb_substr($e->getMessage(), 0, 250)])->save();

            return false;
        }
    }

    /** @return array{colour?: string, logo?: string, heading_font?: string, body_font?: string, style?: string} */
    public static function parse(string $text): array
    {
        $lines = preg_split('/\R/', $text);
        $out = [];

        // 1. Explicit lines win: "forms-colour: #C97A5C", "forms-logo: https://…", "forms-heading-font: Lora", "forms-font: Poppins", "forms-style: sketch".
        foreach ($lines as $line) {
            if (! preg_match('/^\W*forms-(colour|color|logo|heading-font|font|style)\W*[:=]\s*(.+?)\s*$/i', $line, $m)) {
                continue;
            }
            $value = trim($m[2], " \t`*'\"|");
            match (strtolower($m[1])) {
                'colour', 'color' => ($c = self::hex($value)) ? $out['colour'] = $c : null,
                'logo' => ($u = self::imageUrl($value)) ? $out['logo'] = $u : null,
                'heading-font' => ($f = self::fontName($value)) ? $out['heading_font'] = $f : null,
                'font' => ($f = self::fontName($value)) ? $out['body_font'] = $f : null,
                'style' => in_array(strtolower($value), ['sketch', 'plain', 'standard'], true) ? $out['style'] = strtolower($value) : null,
            };
        }

        // 2. Otherwise the colour of buttons and calls to action.
        if (! isset($out['colour'])) {
            foreach ($lines as $line) {
                if (preg_match('/\b(primary button|button|CTA|call to action|accent)/i', $line) && ($c = self::hex($line))) {
                    $out['colour'] = $c;
                    break;
                }
            }
        }

        // 3. Fonts from the typography table: "| Headlines | **Lora** …" and "| Body | **Poppins** …".
        foreach ($lines as $line) {
            if (! isset($out['heading_font']) && preg_match('/^\|\s*(Headlines?|Headings?)\s*\|\s*\*\*([^*]+)\*\*/i', $line, $m)) {
                $out['heading_font'] = self::fontName($m[2]);
            }
            if (! isset($out['body_font']) && preg_match('/^\|\s*Body( text)?\s*\|\s*\*\*([^*]+)\*\*/i', $line, $m)) {
                $out['body_font'] = self::fontName($m[2]);
            }
        }

        // 4. A logo: an image address on a line that talks about the logo.
        if (! isset($out['logo'])) {
            foreach ($lines as $line) {
                if (stripos($line, 'logo') !== false && preg_match('#https://[^\s)\'"`|]+\.(?:svg|png|webp|jpe?g)#i', $line, $m) && ($u = self::imageUrl($m[0]))) {
                    $out['logo'] = $u;
                    break;
                }
            }
        }

        return array_filter($out);
    }

    private static function hex(string $s): ?string
    {
        return preg_match('/#([0-9a-fA-F]{6})\b/', $s, $m) ? '#'.strtoupper($m[1]) : null;
    }

    private static function imageUrl(string $s): ?string
    {
        return preg_match('#^https://[^\s<>"\']{4,240}$#', $s) ? $s : null;
    }

    /** A font family name we can safely put in CSS: letters, numbers, spaces and dashes only. */
    private static function fontName(string $s): ?string
    {
        $s = trim(preg_replace('/\s*\(.*$/', '', $s));

        return preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]{0,40}$/', $s) ? $s : null;
    }
}
