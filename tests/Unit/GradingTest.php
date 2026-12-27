<?php

use App\Domain\Results\Grading;

it('grades fractional percentages without gaps', function (): void {
    expect(Grading::grade(69.5))->toBe('B')->and(Grading::grade(70))->toBe('A')->and(Grading::grade(0))->toBe('F');
});

it('shares positions between tied students', function (): void {
    expect(Grading::positions([5 => 80.0, 6 => 70.0, 7 => 80.0]))->toBe([5 => 1, 6 => 3, 7 => 1]);
});
