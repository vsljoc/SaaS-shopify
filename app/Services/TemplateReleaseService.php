<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteTemplate;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SiteTemplateRepository;
use App\Site\NoAppViews;
use App\Site\PortablePreset;
use App\Site\SitePresets;
use App\Site\TemplateAssets;
use App\Site\TemplateRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Releases a template version from its workspace (design/notes/TEMPLATES.md §3): the workspace's
 * published pages and theme become a portable preset. Page links name pages by slug, pictures are
 * copied to templates/<key>/v<n>/ and referenced as "asset:m<media id>", catalogue links point to
 * /shop and catalogue pickers are emptied (a new site has its own catalogue). Up to 8 products and
 * 6 projects are kept as preview samples. The preset is validated by building it before it is
 * stored; on any failure the copied files are removed and nothing is stored.
 */
class TemplateReleaseService
{
    public function __construct(
        private readonly SiteTemplateRepository $templates,
        private readonly PortablePreset $portable,
        private readonly SitePresets $presets,
        private readonly TemplateAssets $assets,
        private readonly TemplateRegistry $registry,
    ) {}

    /**
     * Why the template cannot be released now, or null when it can.
     *
     * @param  array{status: string, has_published: bool}|null  $workspace
     */
    public static function blockedReason(?array $workspace): ?string
    {
        return match (true) {
            $workspace === null => 'Create a workspace and build the template in the editor first.',
            $workspace['status'] === 'provisioning' => 'The workspace is still being set up.',
            $workspace['status'] !== 'active' => 'The workspace could not be set up. Create it again.',
            ! $workspace['has_published'] => 'Publish the workspace in the editor first.',
            default => null,
        };
    }

    /** @return int the version released */
    public function release(User $actor, SiteTemplate $template, string $note): int
    {
        Gate::forUser($actor)->authorize('manage-templates');
        $workspace = $template->workspace_tenant_id ? Tenant::query()->find($template->workspace_tenant_id) : null;
        if (! $workspace || $workspace->status !== 'active') {
            throw ValidationException::withMessages(['release' => self::blockedReason($workspace ? ['status' => (string) $workspace->status, 'has_published' => false] : null)]);
        }

        $source = $this->portable->read($workspace);
        if ($source['pages'] === [] || $source['theme'] === null) {
            throw ValidationException::withMessages(['release' => 'Publish the workspace in the editor first.']);
        }

        return $this->store($actor, $template->key, mb_substr(trim($note), 0, 200), function (int $version) use ($template, $source, $workspace): array {
            $copied = $this->assets->snapshot($source['media'], $template->key, $version);

            $document = $this->portable->document($source, $copied['assets'], (string) $template->kind);

            return [self::withSampleAddresses($document, $this->memberEmails($workspace)), $copied['files']];
        });
    }

    /** Releases an earlier version's preset again as the newest version. */
    public function restore(User $actor, SiteTemplate $template, int $fromVersion): int
    {
        Gate::forUser($actor)->authorize('manage-templates');
        $old = $this->templates->findVersion($template, $fromVersion);
        if (! $old) {
            throw ValidationException::withMessages(['version' => 'That version no longer exists.']);
        }

        return $this->store($actor, $template->key, 'Restored version '.$fromVersion, static fn (): array => [$old->preset, []]);
    }

    /**
     * Locks the template, builds the preset for the next version number, validates it and stores
     * it as the current preset and a version row.
     *
     * @param  callable(int): array{0: array, 1: list<string>}  $build  version => [preset, files written]
     */
    private function store(User $actor, string $key, string $note, callable $build): int
    {
        $files = [];
        try {
            return $this->templates->connection()->transaction(function () use ($actor, $key, $note, $build, &$files): int {
                $template = $this->templates->lockByKey($key) ?? throw new InvalidArgumentException('Unknown template.');
                $version = $template->version + 1;
                [$preset, $files] = $build($version);
                $this->validate($template, $preset);

                $template->forceFill([
                    'preset' => $preset, 'version' => $version,
                    'released_by' => $actor->getKey(), 'released_at' => now(),
                ])->save();
                $this->templates->storeVersion($template, $version, $preset, $note, (int) $actor->getKey());
                $this->registry->refresh();

                return $version;
            });
        } catch (Throwable $failure) {
            $this->assets->deleteFiles($files);
            throw $failure;
        }
    }

    private function validate(SiteTemplate $template, array $preset): void
    {
        // Rule: templates never show an app view (see NoAppViews).
        if (($found = NoAppViews::find($preset)) !== null) {
            throw ValidationException::withMessages(['release' => 'Templates do not show an app banner, app store buttons or words about an app. Remove it in the workspace and publish again ('.$found.').']);
        }
        try {
            $this->presets->fromDocument($template->key, (string) $template->kind, $preset);
        } catch (ValidationException $failure) {
            $first = collect($failure->errors())->map(static fn (array $m, string $path): string => $path.': '.($m[0] ?? ''))->first();
            throw ValidationException::withMessages(['release' => 'The workspace has a setting a template cannot carry ('.$first.').']);
        } catch (InvalidArgumentException $failure) {
            throw ValidationException::withMessages(['release' => $failure->getMessage()]);
        }
    }

    /** Addresses of the people who can edit the workspace (never released into a template). @return list<string> */
    private function memberEmails(Tenant $workspace): array
    {
        return User::query()->whereIn('id', \Illuminate\Support\Facades\DB::connection(config('tenancy.database.central_connection'))
            ->table('workspace_memberships')->where('workspace_id', $workspace->workspace_id)->select('user_id'))
            ->pluck('email')->filter()->map(static fn ($e): string => (string) $e)->values()->all();
    }

    /**
     * Replaces the given addresses with the sample address hello@shop.example everywhere in the
     * preset (theme and pages); new sites then get their owner's address in its place.
     *
     * @param  list<string>  $emails
     */
    public static function withSampleAddresses(array $preset, array $emails): array
    {
        $emails = array_values(array_filter($emails, static fn (string $e): bool => $e !== ''));
        if ($emails === []) {
            return $preset;
        }
        foreach (['theme', 'pages'] as $key) {
            if (is_array($preset[$key] ?? null)) {
                array_walk_recursive($preset[$key], static function (mixed &$value) use ($emails): void {
                    if (is_string($value) && str_contains($value, '@')) {
                        $value = str_ireplace($emails, 'hello@shop.example', $value);
                    }
                });
            }
        }

        return $preset;
    }
}
