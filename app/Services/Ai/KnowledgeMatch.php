<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Database\Query\Builder;

/**
 * Picks the published text the AI gets for one question. A small knowledge base is sent whole, so an answer never
 * depends on the visitor using the same words. A larger one sends the passages that share the most words with it.
 */
final class KnowledgeMatch
{
    /** The most source text one question may carry, in bytes. */
    public const BUDGET = 14400;

    public const MAX_WHOLE = 40;

    private const PASSAGE = 1100;

    private const COMMON = ['the', 'is', 'are', 'what', 'when', 'where', 'how', 'can', 'you', 'your', 'does', 'do', 'to', 'of', 'and', 'for', 'it', 'in', 'at', 'me', 'please', 'have', 'with', 'this', 'that', 'there', 'would', 'like'];

    /** @return list<array{source_id: string, version_id: string, title: string, text: string}> */
    public static function pick(Builder $published, string $question, string $previous = '', ?KnowledgeMeaning $meaning = null): array
    {
        $size = (clone $published)->reorder()->select([])->selectRaw('COUNT(*) as n, COALESCE(SUM(LENGTH(v.body) + LENGTH(v.title)), 0) as size')->first();
        if ((int) $size->n === 0) {
            return [];
        }
        // LENGTH counts characters on PostgreSQL, so the exact size is checked again below.
        if ((int) $size->n <= self::MAX_WHOLE && (int) $size->size <= self::BUDGET) {
            $rows = (clone $published)->orderBy('v.id')->get();
            if ($rows->sum(fn ($v) => strlen($v->body) + strlen($v->title)) <= self::BUDGET) {
                return $rows->map(fn ($v) => self::source($v, $v->body))->all();
            }
        }
        $words = self::words($question.' '.$previous);
        $matches = $words ? self::matching($published, $words) : [];
        if ($meaning !== null && ($near = $meaning->near($published, trim($previous."\n".$question))) !== []) {
            $matches = self::both($near, $matches);
        }

        // Nothing in common: the start of the first sources still lets the AI greet, or ask what is meant.
        return $matches ?: (clone $published)->orderBy('v.created_at')->orderBy('v.id')->limit(4)->get()
            ->map(fn ($v) => self::source($v, mb_strcut($v->body, 0, 1200, 'UTF-8')))->all();
    }

    /** Words worth searching for. Marks count as letters, or Hindi and Tamil words would break apart. */
    public static function words(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique(array_filter($words, fn ($w) => mb_strlen($w) > 1 && ! in_array($w, self::COMMON, true)))), 0, 12);
    }

    private static function matching(Builder $published, array $words): array
    {
        $patterns = array_map(fn ($w) => '%'.$w.'%', $words); // Letters, marks and numbers only, so no wildcards to escape.
        // A word in the title counts four times as much as one in the text.
        $score = implode(' + ', array_fill(0, count($words), 'CASE WHEN LOWER(v.title) LIKE ? THEN 4 ELSE 0 END + CASE WHEN LOWER(v.body) LIKE ? THEN 1 ELSE 0 END'));
        $bindings = array_merge(...array_map(fn ($p) => [$p, $p], $patterns));

        return (clone $published)->where(function ($q) use ($patterns) {
            foreach ($patterns as $pattern) {
                $q->orWhereRaw('LOWER(v.title) LIKE ?', [$pattern])->orWhereRaw('LOWER(v.body) LIKE ?', [$pattern]);
            }
        })->orderByRaw('('.$score.') DESC', $bindings)->orderBy('v.id')->limit(6)->get()
            ->map(fn ($v) => self::source($v, self::passages($v->body, $words)))->all();
    }

    /** What means the same first, then what shares words with the question, within the budget. */
    private static function both(array $near, array $matches): array
    {
        $out = [];
        $size = 0;
        foreach ([...$near, ...$matches] as $source) {
            $length = strlen($source['text']) + strlen($source['title']);
            if (isset($out[$source['source_id']]) || $size + $length > self::BUDGET || count($out) >= 8) {
                continue;
            }
            $out[$source['source_id']] = $source;
            $size += $length;
        }

        return array_values($out);
    }

    /** The two passages of a long text with the most different search words in them, in reading order. */
    private static function passages(string $body, array $words): string
    {
        if (strlen($body) <= 2 * self::PASSAGE) {
            return $body;
        }
        $passages = self::split($body);
        $scores = [];
        foreach ($passages as $i => $passage) {
            $low = mb_strtolower($passage);
            $scores[$i] = count(array_filter($words, fn ($w) => str_contains($low, $w)));
        }
        arsort($scores);
        $best = array_slice(array_keys($scores), 0, 2);
        sort($best);

        return mb_strcut(implode("\n[…]\n", array_map(fn ($i) => $passages[$i], $best)), 0, 2400, 'UTF-8');
    }

    /** A text in passages of about the same size, cut at line ends where possible. @return list<string> */
    public static function split(string $body): array
    {
        $passages = [];
        $current = '';
        foreach (preg_split('/\n+/', $body) ?: [] as $line) {
            while (strlen($line) > self::PASSAGE) {
                $cut = mb_strcut($line, 0, self::PASSAGE, 'UTF-8');
                $space = strrpos($cut, ' ');
                $cut = $space > self::PASSAGE / 2 ? substr($cut, 0, $space) : $cut;
                $passages[] = trim($current."\n".$cut);
                $current = '';
                $line = ltrim(substr($line, strlen($cut)));
            }
            if ($current !== '' && strlen($current) + strlen($line) > self::PASSAGE) {
                $passages[] = $current;
                $current = '';
            }
            $current = ltrim($current."\n".$line);
        }
        if ($current !== '') {
            $passages[] = $current;
        }

        return $passages;
    }

    private static function source(object $v, string $text): array
    {
        return ['source_id' => $v->source_id, 'version_id' => $v->id, 'title' => $v->title, 'text' => $text];
    }
}
