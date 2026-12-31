<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Models\Tenant;
use App\Support\TenantScope;
use Closure;
use Illuminate\Validation\Validator;

/**
 * Names, web addresses and SKUs that are in use are refused by the repository while it saves. When a form only asks
 * (App\Http\Middleware\CheckBeforeSaving), the same words are given here, so nobody meets them after the last button.
 */
trait AsksTheSite
{
    /** @param Closure(): array<string, string> $refusals runs inside the site; field => message */
    protected function askSite(Validator $validator, Closure $refusals): void
    {
        $validator->after(function (Validator $v) use ($refusals): void {
            $site = $this->isPrecognitive() ? Tenant::query()->find($this->route('tenantId')) : null;
            if ($site === null) {
                return;
            }
            foreach (TenantScope::run($site, $refusals) as $field => $message) {
                if (! $v->errors()->has($field)) {
                    $v->errors()->add($field, $message);
                }
            }
        });
    }
}
