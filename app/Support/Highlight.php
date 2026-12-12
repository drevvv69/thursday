<?php

namespace App\Support;

use App\Services\OrdinanceMatcher;

/** Small helper that marks keywords inside a text (for the compare view). */
class Highlight
{
    /** Returns escaped text with whole-word and exact-phrase matches wrapped in <mark>. */
    public static function words(string $text, array $keywords): string
    {
        $patterns = collect($keywords)
            ->map(fn ($keyword) => OrdinanceMatcher::normalizeText((string) $keyword))
            ->filter()
            ->unique()
            ->map(function ($keyword) {
                $tokens = preg_split('/\s+/u', $keyword, -1, PREG_SPLIT_NO_EMPTY);

                return implode('[\p{P}\p{S}\s]+', array_map(fn ($token) => preg_quote($token, '/'), $tokens));
            })
            ->values()
            ->all();
        usort($patterns, fn ($left, $right) => strlen($right) <=> strlen($left));

        if (! $patterns) {
            return e($text);
        }

        $pattern = '/(?<![\p{L}\p{N}])(?:'.implode('|', $patterns).')(?![\p{L}\p{N}])/iu';
        if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
            return e($text);
        }
        $html = '';
        $offset = 0;

        foreach ($matches[0] as [$match, $matchOffset]) {
            $html .= e(substr($text, $offset, $matchOffset - $offset));
            $html .= '<mark>'.e($match).'</mark>';
            $offset = $matchOffset + strlen($match);
        }

        return $html.e(substr($text, $offset));
    }
}
