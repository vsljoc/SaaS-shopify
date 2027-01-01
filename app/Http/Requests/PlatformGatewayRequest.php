<?php

declare(strict_types=1);

namespace App\Http\Requests;

/** The same fields as a store's gateway form, for the platform owner. */
final class PlatformGatewayRequest extends UpdatePaymentSettingsRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['provider' => (string) $this->route('provider')]);
        parent::prepareForValidation();
    }
}
