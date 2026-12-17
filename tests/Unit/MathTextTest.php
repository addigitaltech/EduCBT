<?php

use App\Domain\QuestionBank\Support\MathText;

it('accepts text with closed formulas and text with none', function (string $text): void {
    expect(MathText::isBalanced($text))->toBeTrue();
})->with([
    'plain' => ['What is the capital of Nigeria?'],
    'inline' => ['Solve $x^2 - 5x + 6 = 0$ for x.'],
    'display' => ['Evaluate $$\frac{a}{b}$$ now.'],
    'two formulas' => ['If $a = 1$ and $b = 2$ then?'],
    'escaped dollar' => ['It costs \$5 and \$10.'],
    'empty' => [''],
]);

it('rejects formulas that are opened and never closed', function (string $text): void {
    expect(MathText::isBalanced($text))->toBeFalse();
})->with([
    'one dollar' => ['Solve $x^2 = 4'],
    'three dollars' => ['$a$ and $b'],
    'display not closed' => ['$$x^2'],
    'mixed' => ['$a$$ b'],
]);

it('gives the same fingerprint to the same question typed with different spacing and case', function (): void {
    expect(MathText::fingerprint("  What  is\n 2+2? "))->toBe(MathText::fingerprint('what is 2+2?'))
        ->and(MathText::fingerprint('What is 2+2?'))->not->toBe(MathText::fingerprint('What is 2+3?'));
});
