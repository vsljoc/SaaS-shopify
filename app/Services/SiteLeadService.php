<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\SiteLead;
use App\Models\User;
use App\Support\TenantScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * The owner's Leads inbox (design/notes/LEADS.md): the messages visitors sent through the site's
 * forms. Anyone who may manage the site may read, archive and delete them.
 */
final class SiteLeadService
{
    public const PER_PAGE = 25;

    /**
     * @return array{leads: LengthAwarePaginator, counts: array<string, int>, ready: bool}
     */
    public function overview(User $actor, Tenant $site, ?string $status, ?string $kind, string $search): array
    {
        $this->authorize($actor, $site);

        return TenantScope::run($site, function () use ($status, $kind, $search): array {
            if (! $this->ready()) {
                return ['leads' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, self::PER_PAGE), 'counts' => [], 'ready' => false];
            }
            $counts = SiteLead::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')
                ->map(fn ($n) => (int) $n)->all();
            $leads = $this->filtered($status, $kind, $search)->latest('id')->paginate(self::PER_PAGE)->withQueryString();

            return ['leads' => $leads, 'counts' => $counts, 'ready' => true];
        });
    }

    /** Opens one lead; a new one becomes read. */
    public function find(User $actor, Tenant $site, int $leadId): SiteLead
    {
        $this->authorize($actor, $site);

        return TenantScope::run($site, function () use ($leadId): SiteLead {
            abort_unless($this->ready(), 404);
            $lead = SiteLead::query()->findOrFail($leadId);
            if ($lead->status === 'new') {
                $lead->forceFill(['status' => 'read', 'read_at' => now()])->save();
            }

            return $lead;
        });
    }

    public function setStatus(User $actor, Tenant $site, int $leadId, string $status): SiteLead
    {
        $this->authorize($actor, $site);
        abort_unless(in_array($status, SiteLead::STATUSES, true), 422);

        return TenantScope::run($site, function () use ($leadId, $status): SiteLead {
            abort_unless($this->ready(), 404);
            $lead = SiteLead::query()->findOrFail($leadId);
            $lead->forceFill(['status' => $status, 'read_at' => $status === 'new' ? null : ($lead->read_at ?? now())])->save();

            return $lead;
        });
    }

    public function delete(User $actor, Tenant $site, int $leadId): void
    {
        $this->authorize($actor, $site);
        TenantScope::run($site, function () use ($leadId): void {
            abort_unless($this->ready(), 404);
            SiteLead::query()->whereKey($leadId)->delete();
        });
    }

    /** New messages, for the sidebar count. */
    public function newCount(Tenant $site): int
    {
        return TenantScope::run($site, fn (): int => $this->ready() ? SiteLead::query()->where('status', 'new')->count() : 0);
    }

    /**
     * Every lead matching the filters, oldest first, in chunks (for the CSV export).
     *
     * @param  callable(SiteLead): void  $each
     */
    public function each(User $actor, Tenant $site, ?string $status, ?string $kind, string $search, callable $each): void
    {
        $this->authorize($actor, $site);
        TenantScope::run($site, function () use ($status, $kind, $search, $each): void {
            if (! $this->ready()) {
                return;
            }
            $this->filtered($status, $kind, $search)->orderBy('id')->chunk(500, function ($leads) use ($each): void {
                foreach ($leads as $lead) {
                    $each($lead);
                }
            });
        });
    }

    private function filtered(?string $status, ?string $kind, string $search): \Illuminate\Database\Eloquent\Builder
    {
        $query = SiteLead::query();
        // "All" leaves the archive out; archived messages have their own tab.
        $status !== null ? $query->where('status', $status) : $query->where('status', '<>', 'archived');
        if ($kind !== null) {
            $query->where('kind', $kind);
        }
        $search = trim($search);
        if ($search !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
            $query->where(fn ($q) => $q->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(email) like ?', [$like])
                ->orWhere('phone', 'like', $like)->orWhereRaw('lower(coalesce(message, \'\')) like ?', [$like]));
        }

        return $query;
    }

    /** False until sites:migrate has added the leads table to this site's schema. */
    private function ready(): bool
    {
        return DB::connection('tenant')->getSchemaBuilder()->hasTable('site_leads');
    }

    private function authorize(User $actor, Tenant $site): void
    {
        abort_unless($actor->can('manage', $site), 403);
    }
}
