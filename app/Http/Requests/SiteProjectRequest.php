<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiteProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));
        return $site !== null && $site->site_type === 'dynamic_website'
            && $this->user()?->can('manage', $site) === true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['required', 'string', 'max:360'],
            'body' => ['required', 'string', 'max:10000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
