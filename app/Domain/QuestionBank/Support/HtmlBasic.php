<?php

namespace App\Domain\QuestionBank\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Question content is stored as a sanitised HTML subset ("html_basic", or "html_math" when it
 * contains formulas). Only a small allow-list of formatting tags survives, with no attributes,
 * so stored content is safe to show. Authors type plain text; this class turns it into HTML and
 * back, and cleans any HTML that arrives from elsewhere (imports, releases).
 */
final class HtmlBasic
{
    public const BASIC = 'html_basic';

    public const MATH = 'html_math';

    private const ALLOWED = ['p', 'strong', 'b', 'em', 'i', 'u', 'sub', 'sup', 'ul', 'ol', 'li'];

    private const DROPPED_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'form', 'textarea', 'select', 'title', 'head'];

    /** Plain text typed by an author becomes paragraphs (blank line) and line breaks (new line). */
    public static function fromText(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        if ($text === '') {
            return '';
        }

        $paragraphs = preg_split('/\n{2,}/', $text) ?: [];

        return implode('', array_map(
            fn (string $p) => '<p>'.str_replace("\n", '<br>', htmlspecialchars(trim($p), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</p>',
            $paragraphs,
        ));
    }

    /** The plain text an author would see when editing. */
    public static function toText(string $html): string
    {
        $text = preg_replace('#</p>\s*<p>#i', "\n\n", $html) ?? $html;
        $text = preg_replace('#<br\s*/?>#i', "\n", $text) ?? $text;
        $text = preg_replace('#<li>#i', "\n- ", $text) ?? $text;
        $text = preg_replace('#</(ul|ol)>#i', "\n", $text) ?? $text;

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** One line of plain text, for lists and search snippets. */
    public static function snippet(string $html, int $limit = 140): string
    {
        return mb_strimwidth(preg_replace('/\s+/u', ' ', self::toText($html)) ?? '', 0, $limit, '…');
    }

    /** "html_math" when the text contains a formula, otherwise "html_basic". */
    public static function formatFor(string $text): string
    {
        return MathText::hasFormula($text) ? self::MATH : self::BASIC;
    }

    /** Keeps only the allow-listed tags, drops all attributes, scripts and unknown tags. */
    public static function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementsByTagName('div')->item(0);

        return $root === null ? '' : self::clean($root);
    }

    private static function clean(DOMNode $node): string
    {
        $out = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $out .= htmlspecialchars($child->nodeValue ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue; // comments and processing instructions are dropped
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROPPED_WITH_CONTENT, true)) {
                continue;
            }

            if ($tag === 'br') {
                $out .= '<br>';

                continue;
            }

            $inner = self::clean($child);
            $out .= in_array($tag, self::ALLOWED, true) ? "<{$tag}>{$inner}</{$tag}>" : $inner;
        }

        return $out;
    }
}
