<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogue;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for the catalogue admin's forms (products, categories, collections): the route's site must
 * be a store the user manages (TenantPolicy::manage), else 403 before any input is read.
 */
abstract class CatalogueRequest extends FormRequest
{
    private ?Tenant $resolvedSite = null;

    public function authorize(): bool
    {
        $site = $this->site();

        return $site !== null && $site->site_type === 'ecommerce' && $this->user()?->can('manage', $site) === true;
    }

    public function site(): ?Tenant
    {
        return $this->resolvedSite ??= Tenant::query()->find($this->route('tenantId'));
    }

    /** Trimmed text with runs of spaces and control characters collapsed to one space. */
    protected static function line(mixed $value): mixed
    {
        return is_string($value) ? trim((string) preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $value)) : $value;
    }

    /** Trimmed text that keeps its line breaks (descriptions). */
    protected static function text(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $value));
    }

    /** Lowercase address part: letters, numbers and single hyphens. */
    protected static function slug(mixed $value): mixed
    {
        return is_string($value) ? strtolower(trim($value)) : $value;
    }
}
