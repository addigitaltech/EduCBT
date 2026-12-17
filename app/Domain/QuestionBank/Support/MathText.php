<?php

namespace App\Domain\QuestionBank\Support;

/**
 * Questions are plain text. Formulas are written between dollar signs, for example
 * $x^2 + 3x = 0$ (inline) or $$\frac{a}{b}$$ (on their own line), and are drawn in the
 * browser by a bundled library, so no internet connection is needed. Nothing here is ever
 * treated as HTML: text is always escaped when shown.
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

    /** Normalises a stem so the same question typed twice can be recognised. */
    public static function fingerprint(string $stem): string
    {
        $normalised = preg_replace('/\s+/u', ' ', mb_strtolower(trim($stem))) ?? '';

        return hash('sha256', $normalised);
    }
}
