<?php

namespace App\Domain\Exams\Support;

/**
 * Picks questions so that topic counts and difficulty counts are met together. Both kinds of
 * count are limits on the same questions, so this is a small flow problem: a topic quota feeds
 * (topic, difficulty) groups, and the groups feed the difficulty counts.
 *
 * A pool row is ['id' => int, 'topic' => int, 'difficulty' => string] where "topic" is the id of the
 * quota topic the question counts towards (0 when the exam has no topic quotas).
 */
final class QuotaPlanner
{
    /**
     * @param  list<array{id: int, topic: int, difficulty: string}>  $pool
     * @param  array<int, int>  $topicQuota  topic id => how many (empty: no topic limits)
     * @param  array<string, int>  $difficultyQuota  difficulty => how many (empty: no difficulty limits)
     * @return array{feasible: bool, picks: list<int>, short: int}
     */
    public static function plan(array $pool, array $topicQuota, array $difficultyQuota, int $total, bool $shuffle = true): array
    {
        $topicKeys = $topicQuota === [] ? [0] : array_keys($topicQuota);
        $diffKeys = $difficultyQuota === [] ? ['*'] : array_keys($difficultyQuota);

        // Group the pool into (topic, difficulty) cells.
        $cells = [];
        foreach ($pool as $row) {
            $topic = $topicQuota === [] ? 0 : $row['topic'];
            $diff = $difficultyQuota === [] ? '*' : $row['difficulty'];

            if (in_array($topic, $topicKeys, true) && in_array($diff, $diffKeys, true)) {
                $cells[$topic.'|'.$diff][] = $row['id'];
            }
        }

        // Node numbering: 0 source, 1 sink, then topics, cells, difficulties.
        $node = 2;
        $topicNode = [];
        foreach ($topicKeys as $key) {
            $topicNode[$key] = $node++;
        }
        $diffNode = [];
        foreach ($diffKeys as $key) {
            $diffNode[$key] = $node++;
        }
        $cellNode = [];
        foreach (array_keys($cells) as $key) {
            $cellNode[$key] = $node++;
        }

        $cap = array_fill(0, $node, array_fill(0, $node, 0));
        foreach ($topicKeys as $key) {
            $cap[0][$topicNode[$key]] = $topicQuota === [] ? $total : $topicQuota[$key];
        }
        foreach ($diffKeys as $key) {
            $cap[$diffNode[$key]][1] = $difficultyQuota === [] ? $total : $difficultyQuota[$key];
        }

        $keys = array_keys($cells);
        if ($shuffle) {
            shuffle($keys);
        }
        foreach ($keys as $key) {
            [$topic, $diff] = explode('|', $key, 2);
            $cap[$topicNode[(int) $topic]][$cellNode[$key]] = count($cells[$key]);
            $cap[$cellNode[$key]][$diffNode[$diff]] = count($cells[$key]);
        }

        $flow = self::maxFlow($cap, $node);

        $picks = [];
        foreach ($keys as $key) {
            [, $diff] = explode('|', $key, 2);
            $used = $cap[$diffNode[$diff]][$cellNode[$key]]; // flow pushed through the cell shows up on the reverse edge
            $ids = $cells[$key];
            if ($shuffle) {
                shuffle($ids);
            }
            array_push($picks, ...array_slice($ids, 0, $used));
        }

        return ['feasible' => $flow === $total, 'picks' => $picks, 'short' => max(0, $total - $flow)];
    }

    /** Edmonds-Karp on a capacity matrix. The matrix is updated in place, so reverse edges hold the flow. */
    private static function maxFlow(array &$cap, int $n): int
    {
        $flow = 0;

        while (true) {
            $parent = array_fill(0, $n, -1);
            $parent[0] = 0;
            $queue = [0];

            for ($head = 0; $head < count($queue) && $parent[1] === -1; $head++) {
                $u = $queue[$head];
                for ($v = 0; $v < $n; $v++) {
                    if ($parent[$v] === -1 && $cap[$u][$v] > 0) {
                        $parent[$v] = $u;
                        $queue[] = $v;
                    }
                }
            }

            if ($parent[1] === -1) {
                return $flow;
            }

            $push = PHP_INT_MAX;
            for ($v = 1; $v !== 0; $v = $parent[$v]) {
                $push = min($push, $cap[$parent[$v]][$v]);
            }
            for ($v = 1; $v !== 0; $v = $parent[$v]) {
                $cap[$parent[$v]][$v] -= $push;
                $cap[$v][$parent[$v]] += $push;
            }
            $flow += $push;
        }
    }
}
