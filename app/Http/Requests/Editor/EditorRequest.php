<?php

declare(strict_types=1);

namespace App\Http\Requests\Editor;

use App\Models\Tenant;
use App\Site\PageSlugs;
use App\Support\SiteAccess;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for the page builder's JSON requests: the route's site must be one the user manages
 * (outsiders 404, workspace staff 403) before any input is validated.
 */
abstract class EditorRequest extends FormRequest
{
    private ?Tenant $resolvedSite = null;

    public function authorize(): bool
    {
        SiteAccess::authorizeManage($this->user(), $this->site());

        return true;
    }

    public function site(): ?Tenant
    {
        return $this->resolvedSite ??= Tenant::query()->find($this->route('tenantId'));
    }

    /** Slug format and reserved words, with messages an owner can act on. */
    protected function slugRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! PageSlugs::isValid($value)) {
                $fail('Use lowercase letters, numbers and single hyphens, like "our-story".');

                return;
            }
            if (PageSlugs::isReserved($value)) {
                $fail('"'.$value.'" is used by the site itself. Choose another address.');
            }
        };
    }
}
