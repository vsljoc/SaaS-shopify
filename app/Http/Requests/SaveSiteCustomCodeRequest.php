<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;

class SaveSiteCustomCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));
        return $site !== null && $this->user()?->can('manage', $site) === true;
    }

    public function rules(): array
    {
        return [
            'page_id' => ['nullable', 'integer', 'min:1'],
            'html' => ['nullable', 'string', 'max:20000'],
            'css' => ['nullable', 'string', 'max:50000'],
            'js' => ['nullable', 'string', 'max:50000'],
        ];
    }
}
