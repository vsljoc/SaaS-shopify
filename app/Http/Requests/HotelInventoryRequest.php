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

    /** The form asks for rupees; the price is kept in paise. */
    protected function prepareForValidation(): void
    {
        if ($this->filled('nightly_rate') && preg_match('/^\d{1,7}(\.\d{1,2})?$/', (string) $this->input('nightly_rate'))) {
            $this->merge(['nightly_rate_minor' => \App\Support\Rupees::toMinor((string) $this->input('nightly_rate'))]);
        }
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
