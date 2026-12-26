<?php

use App\Domain\Exams\Support\QuotaPlanner;

function poolRows(array $spec): array
{
    $rows = [];
    $id = 1;

    foreach ($spec as [$topic, $difficulty, $count]) {
        for ($i = 0; $i < $count; $i++) {
            $rows[] = ['id' => $id++, 'topic' => $topic, 'difficulty' => $difficulty];
        }
    }

    return $rows;
}

function countBy(array $pool, array $picks, string $key): array
{
    $byId = collect($pool)->keyBy('id');

    return collect($picks)->map(fn ($id) => $byId[$id][$key])->countBy()->sortKeys()->all();
}

it('draws the asked number from a pool with no other limits', function (): void {
    $pool = poolRows([[0, 'easy', 6], [0, 'hard', 6]]);
    $plan = QuotaPlanner::plan($pool, [], [], 5);

    expect($plan['feasible'])->toBeTrue()->and($plan['picks'])->toHaveCount(5)->and(array_unique($plan['picks']))->toHaveCount(5);
});

it('is not feasible when the pool is too small', function (): void {
    $plan = QuotaPlanner::plan(poolRows([[0, 'easy', 3]]), [], [], 5);

    expect($plan['feasible'])->toBeFalse()->and($plan['short'])->toBe(2);
});

it('meets topic counts exactly', function (): void {
    $pool = poolRows([[1, 'easy', 5], [1, 'hard', 5], [2, 'easy', 5], [3, 'hard', 5]]);
    $plan = QuotaPlanner::plan($pool, [1 => 3, 2 => 2, 3 => 1], [], 6);

    expect($plan['feasible'])->toBeTrue()->and(countBy($pool, $plan['picks'], 'topic'))->toBe([1 => 3, 2 => 2, 3 => 1]);
});

it('meets difficulty counts exactly', function (): void {
    $pool = poolRows([[0, 'easy', 10], [0, 'medium', 10], [0, 'hard', 10]]);
    $plan = QuotaPlanner::plan($pool, [], ['easy' => 4, 'medium' => 3, 'hard' => 3], 10);

    expect($plan['feasible'])->toBeTrue()->and(countBy($pool, $plan['picks'], 'difficulty'))->toBe(['easy' => 4, 'hard' => 3, 'medium' => 3]);
});

it('meets topic and difficulty counts together when a naive draw would fail', function (): void {
    // Topic 1 has only easy questions and topic 2 only hard ones: 2 easy + 2 hard needs exactly 2 from each topic.
    $pool = poolRows([[1, 'easy', 2], [2, 'hard', 2], [1, 'hard', 0]]);
    $plan = QuotaPlanner::plan($pool, [1 => 2, 2 => 2], ['easy' => 2, 'hard' => 2], 4);

    expect($plan['feasible'])->toBeTrue()
        ->and(countBy($pool, $plan['picks'], 'topic'))->toBe([1 => 2, 2 => 2])
        ->and(countBy($pool, $plan['picks'], 'difficulty'))->toBe(['easy' => 2, 'hard' => 2]);
});

it('says so when topic and difficulty counts cannot both be met', function (): void {
    $pool = poolRows([[1, 'easy', 5], [2, 'easy', 5]]);
    $plan = QuotaPlanner::plan($pool, [1 => 2, 2 => 2], ['hard' => 4], 4);

    expect($plan['feasible'])->toBeFalse();
});

it('uses a different draw each time when it has a choice', function (): void {
    $pool = poolRows([[0, 'easy', 40]]);
    $draws = collect(range(1, 6))->map(fn () => implode(',', QuotaPlanner::plan($pool, [], [], 5)['picks']))->unique();

    expect($draws->count())->toBeGreaterThan(1);
});
