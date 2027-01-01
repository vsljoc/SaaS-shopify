<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Repositories\PlatformSettingsRepository;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Finds published text that means the same as a question, also when it shares no word with it or is in another
 * language. Uses a key of OpenAI that may see knowledge. Off until the platform owner switches it on; whatever goes
 * wrong here, the search by words still works.
 */
final class KnowledgeMeaning
{
    use AiDatabase;

    public const SETTING = 'ai_meaning';

    public const MODELS = ['text-embedding-3-small', 'text-embedding-3-large'];

    private const SIZE = 512;

    /** Below this two texts have little to do with each other. */
    private const NEAR = 0.25;

    private const MOST_PASSAGES = 6000;

    public function __construct(private readonly PlatformSettingsRepository $settings) {}

    /** The key and model to use, or null while this is off. */
    private function route(): ?object
    {
        $chosen = rescue(fn (): array => $this->settings->read(self::SETTING), [], false);
        if (! ($chosen['on'] ?? false) || ! in_array($chosen['model'] ?? '', self::MODELS, true)) {
            return null;
        }
        $key = $this->db()->table('ai_credentials')->where('id', (int) ($chosen['credential_id'] ?? 0))->where(['provider' => 'openai', 'enabled' => true, 'consent' => true, 'knowledge_consent' => true])->first();
        if ($key !== null) {
            $key->model = $chosen['model'];
        }

        return $key;
    }

    /** @return list<array{source_id: string, version_id: string, title: string, text: string}> the closest first */
    public function near(Builder $published, string $question): array
    {
        try {
            $route = $this->route();
            if ($route === null || $question === '') {
                return [];
            }
            $versions = (clone $published)->reorder()->get()->keyBy('id');
            // One question is looked up several times until it is answered, and has to find the same every time.
            $ids = Cache::remember('ai.near.'.hash('sha256', $route->model.'|'.$versions->keys()->sort()->implode(',').'|'.$question), 900, fn (): array => $this->closest($route, $versions->keys()->all(), $question));
            $rows = $ids === [] ? collect() : $this->db()->table('ai_passages')->whereIn('id', $ids)->whereIn('version_id', $versions->keys()->all())->get()->sortBy(static fn ($r) => array_search((int) $r->id, $ids, true));
            $out = [];
            foreach ($rows->groupBy('version_id') as $version => $parts) {
                $v = $versions[$version];
                $out[] = ['source_id' => $v->source_id, 'version_id' => $v->id, 'title' => $v->title, 'text' => $parts->sortBy('part')->pluck('body')->implode("\n[…]\n")];
            }

            return $out;
        } catch (Throwable $failure) {
            report($failure);

            return [];
        }
    }

    /** @param list<string> $versions @return list<int> */
    private function closest(object $route, array $versions, string $question): array
    {
        $q = $this->embed($route, [mb_substr($question, -4000)], 4)[0] ?? null;
        if ($q === null) {
            return [];
        }
        $scores = [];
        $this->db()->table('ai_passages')->whereIn('version_id', $versions)->where('model', $route->model)->orderBy('id')->limit(self::MOST_PASSAGES)->select('id', 'vector')->chunk(1000, function ($rows) use (&$scores, $q): void {
            foreach ($rows as $row) {
                $sum = 0.0;
                foreach (self::unpack($row->vector) as $i => $n) {
                    $sum += $n * $q[$i];
                }
                if ($sum >= self::NEAR) {
                    $scores[(int) $row->id] = $sum;
                }
            }
        });
        arsort($scores);

        return array_slice(array_keys($scores), 0, 8);
    }

    /** Makes published text findable. @return int how many versions were done */
    public function index(int $most = 10): int
    {
        $route = $this->route();
        if ($route === null) {
            return 0;
        }
        $waiting = $this->db()->table('ai_knowledge_release_items as i')->join('ai_assistants as a', 'a.active_release_id', '=', 'i.release_id')->join('ai_knowledge_versions as v', 'v.id', '=', 'i.version_id')
            ->where('v.status', 'approved')->whereNotExists(fn ($q) => $q->from('ai_passages as p')->whereColumn('p.version_id', 'v.id')->where('p.model', $route->model))
            ->distinct()->limit($most)->get(['v.id', 'v.title', 'v.body']);
        $done = 0;
        foreach ($waiting as $v) {
            $parts = array_slice(array_values(array_filter(KnowledgeMatch::split((string) $v->body), static fn (string $p): bool => trim($p) !== '')), 0, 500) ?: [(string) $v->title];
            $rows = [];
            foreach (array_chunk($parts, 64, true) as $some) {
                $vectors = $this->embed($route, array_map(static fn (string $p): string => $v->title."\n".$p, array_values($some)), 20);
                if ($vectors === null) {
                    return $done; // The provider does not answer now. The next run goes on here.
                }
                foreach (array_keys($some) as $n => $part) {
                    $rows[] = ['version_id' => $v->id, 'model' => $route->model, 'part' => $part, 'body' => $some[$part], 'vector' => base64_encode(pack('g*', ...$vectors[$n]))];
                }
            }
            $this->db()->transaction(fn () => collect($rows)->chunk(100)->each(fn ($some) => $this->db()->table('ai_passages')->insertOrIgnore($some->values()->all())));
            $done++;
        }
        // Text that is no longer published, or was made with another model, is not kept.
        $this->db()->table('ai_passages')->where(fn ($q) => $q->where('model', '!=', $route->model)->orWhereNotIn('version_id', $this->db()->table('ai_knowledge_release_items as i')->join('ai_assistants as a', 'a.active_release_id', '=', 'i.release_id')->select('i.version_id')))->delete();

        return $done;
    }

    /** @param list<string> $texts @return list<list<float>>|null of length one, in the same order */
    private function embed(object $route, array $texts, int $seconds): ?array
    {
        $answer = rescue(fn () => Http::acceptJson()->connectTimeout(3)->timeout($seconds)->withoutRedirecting()->withToken(Crypt::decryptString($route->secret))
            ->post('https://api.openai.com/v1/embeddings', ['model' => $route->model, 'input' => $texts, 'dimensions' => self::SIZE, 'encoding_format' => 'float']), null, false);
        $data = $answer?->successful() ? $answer->json() : null;
        if (! is_array($data) || count($data['data'] ?? []) !== count($texts)) {
            return null;
        }
        $this->db()->table('ai_embedding_use')->upsert([['day' => now()->toDateString(), 'model' => $route->model, 'requests' => 1, 'tokens' => (int) ($data['usage']['total_tokens'] ?? 0)]], ['day', 'model'],
            ['requests' => DB::raw('ai_embedding_use.requests + excluded.requests'), 'tokens' => DB::raw('ai_embedding_use.tokens + excluded.tokens')]);
        $out = [];
        foreach ($data['data'] as $row) {
            $v = array_map(floatval(...), (array) ($row['embedding'] ?? []));
            $length = sqrt(array_sum(array_map(static fn (float $n): float => $n * $n, $v)));
            if (count($v) !== self::SIZE || $length <= 0) {
                return null;
            }
            $out[(int) $row['index']] = array_map(static fn (float $n): float => $n / $length, $v);
        }
        ksort($out);

        return array_values($out);
    }

    /** @return list<float> */
    private static function unpack(string $vector): array
    {
        return array_values(unpack('g*', (string) base64_decode($vector)) ?: []);
    }

    /** @return array{published: int, ready: int} */
    public function progress(): array
    {
        $published = $this->db()->table('ai_knowledge_release_items as i')->join('ai_assistants as a', 'a.active_release_id', '=', 'i.release_id')->join('ai_knowledge_versions as v', 'v.id', '=', 'i.version_id')->where('v.status', 'approved');
        $model = (string) ($this->settings->read(self::SETTING)['model'] ?? '');

        return ['published' => (clone $published)->distinct()->count('v.id'), 'ready' => (clone $published)->whereExists(fn ($q) => $q->from('ai_passages as p')->whereColumn('p.version_id', 'v.id')->where('p.model', $model))->distinct()->count('v.id')];
    }
}
