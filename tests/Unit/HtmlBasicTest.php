<?php

use App\Domain\QuestionBank\Support\HtmlBasic;

it('keeps a small set of formatting tags and nothing else', function (): void {
    $clean = HtmlBasic::sanitize('<p>Hello <strong>bold</strong> and <em>italic</em> x<sup>2</sup><br>next</p><ul><li>one</li></ul>');

    expect($clean)->toBe('<p>Hello <strong>bold</strong> and <em>italic</em> x<sup>2</sup><br>next</p><ul><li>one</li></ul>');
});

it('removes scripts, event handlers, styles, links and every attribute', function (string $dirty, string $expected): void {
    expect(HtmlBasic::sanitize($dirty))->toBe($expected);
})->with([
    'script' => ['<p>a</p><script>alert(1)</script>', '<p>a</p>'],
    'inline handler' => ['<p onclick="steal()">a</p>', '<p>a</p>'],
    'style attribute' => ['<p style="color:red">a</p>', '<p>a</p>'],
    'link becomes text' => ['<a href="javascript:alert(1)">click</a>', 'click'],
    'image dropped' => ['<img src=x onerror=alert(1)>text', 'text'],
    'iframe with content' => ['<iframe src="http://evil.test">hidden</iframe>ok', 'ok'],
    'svg with script' => ['<svg><script>alert(1)</script></svg>ok', 'ok'],
    'comment' => ['a<!-- secret -->b', 'ab'],
    'unknown tag unwrapped' => ['<div><span>kept</span></div>', 'kept'],
]);

it('re-escapes angle brackets and ampersands in text', function (): void {
    expect(HtmlBasic::sanitize('<p>1 &lt; 2 &amp; 3 &gt; 2</p>'))->toBe('<p>1 &lt; 2 &amp; 3 &gt; 2</p>');
});

it('turns plain text into paragraphs and line breaks, escaping everything', function (): void {
    $html = HtmlBasic::fromText("First line\nsecond line\n\nNew <b>paragraph</b> & more");

    expect($html)->toBe('<p>First line<br>second line</p><p>New &lt;b&gt;paragraph&lt;/b&gt; &amp; more</p>');
    expect(HtmlBasic::fromText('   '))->toBe('');
});

it('gives back the same plain text the author typed', function (string $text): void {
    expect(HtmlBasic::toText(HtmlBasic::fromText($text)))->toBe($text);
})->with([
    'one line' => ['What is $2 + 2$?'],
    'two paragraphs' => ["One\n\nTwo"],
    'line break' => ["One\nTwo"],
    'symbols' => ['a < b & c > d "quoted" \'single\''],
    'formula' => ['Solve $x^2 - 5x + 6 = 0$ for x.'],
]);

it('marks content that contains a formula as html_math', function (): void {
    expect(HtmlBasic::formatFor('Capital of Nigeria?'))->toBe('html_basic')
        ->and(HtmlBasic::formatFor('Solve $x^2 = 4$'))->toBe('html_math')
        ->and(HtmlBasic::formatFor('It costs \$5 and \$10'))->toBe('html_basic');
});

it('makes a one-line snippet', function (): void {
    expect(HtmlBasic::snippet('<p>First</p><p>Second '.str_repeat('x', 300).'</p>', 20))->toHaveLength(20)->toStartWith('First Second');
});
