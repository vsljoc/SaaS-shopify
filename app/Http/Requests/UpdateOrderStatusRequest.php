<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use App\Models\Tenant\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A status change from the merchant. Which moves are allowed depends on the order's current
 * status, so StoreOrderService checks that against the locked order.
 */
class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));

        return $site !== null && ($this->user()?->can('manage', $site) ?? false);
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(Order::statuses())],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'Choose the new status.',
            'status.in' => 'Choose one of the statuses listed.',
            'note.max' => 'Keep the note to 500 characters.',
        ];
    }
}
