<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KnowledgeService
{
    use AiDatabase;

    public function __construct(private AiCredits $credits, private AiPlans $plans) {}

    public function assistant(User $user, string $id, bool $manage = true): object
    {
        $assistant = $this->db()->table('ai_assistants')->where('id', $id)->firstOrFail();
        $workspace = $this->credits->workspace($user, $assistant->workspace_id);
        if ($manage) {
            abort_unless($user->isSuperAdmin() || (int) $workspace->owner_id === (int) $user->id || $this->db()->table('workspace_memberships')->where(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'role' => 'admin'])->exists(), 403);
        }

        return $assistant;
    }

    public function usage(string $workspace): array
    {
        return ['sources' => $this->db()->table('ai_knowledge_sources')->where('workspace_id', $workspace)->whereNull('revoked_at')->count(),
            'bytes' => (int) $this->db()->table('ai_knowledge_versions as v')->join('ai_knowledge_sources as s', 's.id', '=', 'v.source_id')->where('s.workspace_id', $workspace)->sum('v.stored_bytes'),
            'source_limit' => $this->plans->limit($workspace, 'ai.sources'), 'byte_limit' => $this->plans->limit($workspace, 'ai.knowledge_bytes')];
    }

    private function lock(object $assistant): object
    {
        $this->db()->table('workspaces')->where('id', $assistant->workspace_id)->lockForUpdate()->firstOrFail();

        return $this->db()->table('ai_assistants')->where('id', $assistant->id)->lockForUpdate()->firstOrFail();
    }

    private function quota(object $assistant, int $bytes, bool $new): void
    {
        $this->plans->sync($assistant->workspace_id);
        $a = $this->db()->table('ai_assistants')->where('id', $assistant->id)->firstOrFail();
        if (! $a->active || $a->suspended) {
            throw ValidationException::withMessages(['knowledge' => 'Activate this assistant on a plan with available assistant slots first.']);
        }
        $usage = $this->usage($assistant->workspace_id);
        if (($new && $usage['sources'] >= $usage['source_limit']) || $usage['sources'] > $usage['source_limit'] || $usage['byte_limit'] === 0 || $usage['byte_limit'] < $usage['bytes'] + $bytes) {
            throw ValidationException::withMessages(['knowledge' => 'This workspace has reached its knowledge source or storage allowance. Remove unused sources or upgrade the plan. All retained versions count toward storage.']);
        }
    }

    public function add(User $user, string $assistantId, array $data, string $bytes, string $format, ?string $filename, ?string $sourceId = null, ?string $expected = null, ?string $url = null): string
    {
        $a = $this->assistant($user, $assistantId);
        if (strlen($bytes) > 2097152) {
            throw ValidationException::withMessages(['file' => 'Files must be at most 2 MB.']);
        }
        $encoded = base64_encode($bytes);
        // Reserve worst-case normalized text and metadata while extraction is pending.
        $reservedBytes = strlen($encoded) + OkfDocument::MAX_BODY + 32768;

        return $this->db()->transaction(function () use ($a, $user, $data, $encoded, $format, $filename, $sourceId, $expected, $reservedBytes, $url) {
            $this->lock($a);
            $source = $sourceId ? $this->db()->table('ai_knowledge_sources')->where(['id' => $sourceId, 'assistant_id' => $a->id])->whereNull('revoked_at')->firstOrFail() : null;
            if ($source) {
                abort_unless($expected === $source->latest_version_id, 409, 'This source changed. Reload before saving.');
            }
            $this->quota($a, $reservedBytes, ! $source);
            $sourceId = $source?->id ?? (string) Str::uuid();
            $versionId = (string) Str::uuid();
            if (! $source) {
                $this->db()->table('ai_knowledge_sources')->insert(['id' => $sourceId, 'assistant_id' => $a->id, 'workspace_id' => $a->workspace_id, 'title' => $data['title'], 'created_at' => now(), 'updated_at' => now()]);
            }
            $number = 1 + (int) $this->db()->table('ai_knowledge_versions')->where('source_id', $sourceId)->max('number');
            $this->db()->table('ai_knowledge_versions')->insert(['id' => $versionId, 'source_id' => $sourceId, 'number' => $number, 'title' => $data['title'], 'audience' => $data['audience'], 'format' => $format, 'filename' => $filename, 'source_url' => $url, 'original' => $encoded, 'stored_bytes' => $reservedBytes, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            // Tighten immediately; widening to public requires a new approved publication.
            $audience = $data['audience'] === 'editor' ? 'editor' : ($source->audience ?? 'editor');
            $this->db()->table('ai_knowledge_sources')->where('id', $sourceId)->update(['title' => $data['title'], 'audience' => $audience, 'latest_version_id' => $versionId, 'updated_at' => now()]);
            $this->bump($a->id);

            return $versionId;
        });
    }

    public function process(string $id): void
    {
        $claimed = $this->db()->table('ai_knowledge_versions')->where('id', $id)->where('status', 'processing')->update(['status' => 'extracting', 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $v = $this->db()->table('ai_knowledge_versions')->where('id', $id)->firstOrFail();
        try {
            $source = $this->db()->table('ai_knowledge_sources')->where('id', $v->source_id)->whereNull('revoked_at')->firstOrFail();
            $user = User::on(config('tenancy.database.central_connection'))->findOrFail($v->created_by);
            $a = $this->assistant($user, $source->assistant_id);
            $extracted = app(KnowledgeExtractor::class)->extract($v->format, base64_decode($v->original, true));
            $metadata = json_encode($extracted['metadata'], JSON_THROW_ON_ERROR);
            $size = strlen($v->original) + strlen($extracted['body']) + strlen($metadata);
            $this->db()->transaction(function () use ($a, $id, $v, $size, $extracted, $metadata, $user) {
                $this->lock($a);
                $this->assistant($user, $a->id);
                $current = $this->db()->table('ai_knowledge_versions')->where('id', $id)->firstOrFail();
                $source = $this->db()->table('ai_knowledge_sources')->where('id', $v->source_id)->firstOrFail();
                if ($source->revoked_at || $current->status !== 'extracting') {
                    return;
                }
                $this->quota($a, $size - (int) $v->stored_bytes, false);
                $this->db()->table('ai_knowledge_versions')->where('id', $id)->update(['body' => $extracted['body'], 'metadata' => $metadata, 'stored_bytes' => $size, 'status' => 'draft', 'error' => null, 'updated_at' => now()]);
                $this->bump($a->id);
            });
        } catch (\Throwable $e) {
            $message = $e instanceof ValidationException ? $e->getMessage() : 'Extraction could not finish. Check file format, plan allowance and your workspace access, then retry.';
            $this->db()->table('ai_knowledge_versions')->where('id', $id)->where('status', 'extracting')->update(['status' => 'failed', 'error' => mb_substr($message, 0, 300), 'stored_bytes' => strlen($v->original), 'updated_at' => now()]);
        }
    }

    public function review(User $user, string $assistant, string $version): void
    {
        $a = $this->assistant($user, $assistant);
        $this->db()->transaction(function () use ($user, $a, $version) {
            $this->lock($a);
            $v = $this->db()->table('ai_knowledge_versions as v')->join('ai_knowledge_sources as s', 's.id', '=', 'v.source_id')->where('v.id', $version)->where('s.assistant_id', $a->id)->whereNull('s.revoked_at')->select('v.*', 's.latest_version_id')->firstOrFail();
            abort_unless($v->latest_version_id === $version, 409, 'Review the latest version of this source.');
            if ($v->status === 'approved') {
                return;
            }
            abort_unless($v->status === 'draft', 409, 'Extraction must finish before review.');
            $this->db()->table('ai_knowledge_versions')->where('id', $version)->update(['status' => 'approved', 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'updated_at' => now()]);
            $this->bump($a->id);
        });
    }

    public function publish(User $user, string $assistant, int $revision): string
    {
        $a = $this->assistant($user, $assistant);

        return $this->db()->transaction(function () use ($user, $a, $revision) {
            $a = $this->lock($a);
            abort_unless((int) $a->knowledge_revision === $revision, 409, 'Knowledge changed since this page loaded. Reload and review before publishing.');
            $this->quota($a, 0, false);
            $old = $this->db()->table('ai_knowledge_releases')->where(['assistant_id' => $a->id, 'draft_revision' => $revision])->first();
            if ($old) {
                return $old->id;
            }
            $items = $this->db()->table('ai_knowledge_sources as s')->join('ai_knowledge_versions as v', 'v.id', '=', 's.latest_version_id')->where('s.assistant_id', $a->id)->whereNull('s.revoked_at')->select('s.id as source_id', 'v.id', 'v.status', 'v.audience')->get();
            if ($items->contains(fn ($v) => $v->status !== 'approved')) {
                throw ValidationException::withMessages(['publish' => 'Review and approve every current source before publishing. Your previous release remains active.']);
            }
            $id = (string) Str::uuid();
            $number = 1 + (int) $this->db()->table('ai_knowledge_releases')->where('assistant_id', $a->id)->max('number');
            $this->db()->table('ai_knowledge_releases')->insert(['id' => $id, 'assistant_id' => $a->id, 'number' => $number, 'draft_revision' => $revision, 'published_by' => $user->id, 'created_at' => now()]);
            foreach ($items as $item) {
                $this->db()->table('ai_knowledge_release_items')->insert(['release_id' => $id, 'source_id' => $item->source_id, 'version_id' => $item->id]);
                $this->db()->table('ai_knowledge_sources')->where('id', $item->source_id)->update(['audience' => $item->audience, 'updated_at' => now()]);
            }
            $this->db()->table('ai_assistants')->where('id', $a->id)->update(['active_release_id' => $id, 'updated_at' => now()]);

            return $id;
        });
    }

    public function delete(User $user, string $assistant, string $sourceId): void
    {
        $a = $this->assistant($user, $assistant);
        $this->db()->transaction(function () use ($a, $sourceId) {
            $this->lock($a);
            $s = $this->db()->table('ai_knowledge_sources')->where(['id' => $sourceId, 'assistant_id' => $a->id])->firstOrFail();
            if ($s->revoked_at) {
                return;
            }
            $this->db()->table('ai_knowledge_sources')->where('id', $sourceId)->update(['revoked_at' => now(), 'title' => 'Removed source', 'audience' => 'editor', 'updated_at' => now()]);
            // Keep only tombstones so old release manifests cannot revive deleted text.
            $this->db()->table('ai_knowledge_versions')->where('source_id', $sourceId)->update(['original' => '', 'body' => null, 'metadata' => null, 'filename' => null, 'title' => 'Removed source', 'stored_bytes' => 0, 'status' => 'removed', 'error' => null, 'updated_at' => now()]);
            $this->bump($a->id);
        });
    }

    public function published(User $user, string $assistant, bool $publicOnly = false, string $search = '')
    {
        $query = $this->publishedQuery($user, $assistant, $publicOnly);
        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
            $query->where(fn ($q) => $q->whereRaw("LOWER(v.title) LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("LOWER(v.body) LIKE ? ESCAPE '!'", [$pattern]));
        }

        return $query->orderBy('v.title')->limit(50)->get();
    }

    public function publishedQuery(User $user, string $assistant, bool $publicOnly = false)
    {
        $a = $this->assistant($user, $assistant); // Knowledge is manager-only until explicit reviewer roles exist.
        $this->plans->sync($a->workspace_id);
        $a = $this->db()->table('ai_assistants')->where('id', $assistant)->firstOrFail();
        $usage = $this->usage($a->workspace_id);
        $eligible = $a->active && ! $a->suspended && $a->active_release_id && $usage['sources'] <= $usage['source_limit'] && $usage['bytes'] <= $usage['byte_limit'] && $usage['byte_limit'] > 0;

        return $this->db()->table('ai_knowledge_release_items as i')->join('ai_knowledge_sources as s', 's.id', '=', 'i.source_id')->join('ai_knowledge_versions as v', 'v.id', '=', 'i.version_id')
            ->where('i.release_id', $a->active_release_id)->where('s.assistant_id', $a->id)->whereNull('s.revoked_at')->where('v.status', 'approved')
            ->when(! $eligible, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($publicOnly, fn ($q) => $q->where('s.audience', 'public')->where('v.audience', 'public'))
            ->select('v.id', 'v.source_id', 'v.number', 'v.title', 'v.audience', 'v.body', 'v.metadata', 'v.status', 'v.created_by', 'v.created_at', 'v.reviewed_by', 'v.reviewed_at');
    }

    private function bump(string $assistant): void
    {
        $this->db()->table('ai_assistants')->where('id', $assistant)->increment('knowledge_revision');
    }
}
