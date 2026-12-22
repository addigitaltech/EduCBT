<?php

namespace App\Domain\QuestionBank\Support;

/**
 * Formulas are written between dollar signs: $x^2 + 3x = 0$ (inline) or $$\frac{a}{b}$$
 * (on their own line). They are drawn in the browser by a bundled library, so no internet
 * connection is needed.
 */
final class MathText
{
    /** True when every formula that was opened is also closed. A \$ is a plain dollar sign. */
    public static function isBalanced(string $text): bool
    {
        $text = str_replace('\\$', '', $text);
        preg_match_all('/\$\$|\$/', $text, $matches);

        $open = null;

        foreach ($matches[0] as $token) {
            if ($open === null) {
                $open = $token;
            } elseif ($open === $token) {
                $open = null;
            } else {
                return false;
            }
        }

        return $open === null;
    }

    public static function hasFormula(string $text): bool
    {
        return (bool) preg_match('/(?<!\\\\)\$[^$]+(?<!\\\\)\$/', $text);
    }

    /** Normalises text so the same question typed twice can be recognised. */
    public static function fingerprint(string $text): string
    {
        $normalised = preg_replace('/\s+/u', ' ', mb_strtolower(trim($text))) ?? '';

        return hash('sha256', $normalised);
    }
}
