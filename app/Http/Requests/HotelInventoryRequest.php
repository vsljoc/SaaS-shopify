<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use App\Services\HotelBookingService;
use Illuminate\Foundation\Http\FormRequest;

class HotelInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));

        return $site && HotelBookingService::isHotelSite($site) && $this->user()?->can('manage', $site) === true;
    }

    public function rules(): array
    {
        return [
            'stay_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'available_units' => ['required', 'integer', 'min:0', 'max:1000'],
            'nightly_rate_minor' => ['nullable', 'integer', 'min:100', 'max:100000000'],
        ];
    }
}
