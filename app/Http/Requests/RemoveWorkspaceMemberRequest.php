<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;

class RemoveWorkspaceMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));

        return $site && $this->user()?->can('invite', $site);
    }

    public function rules(): array
    {
        return [];
    }
}
