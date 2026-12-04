<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;

class WorkspaceInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));

        return $site && $this->user()?->can('invite', $site);
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'in:admin,staff'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Enter the email address to invite.',
            'email.email' => 'Enter a full email address, like name@yourbusiness.in.',
            'email.max' => 'Keep the email address to 255 characters.',
            'role.required' => 'Choose Admin or Staff.',
            'role.in' => 'Choose Admin or Staff.',
        ];
    }
}
