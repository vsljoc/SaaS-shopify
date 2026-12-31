<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use App\Services\HotelBookingService;
use Illuminate\Foundation\Http\FormRequest;

class HotelRoomRequest extends FormRequest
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
            'hotel_location_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'capacity' => ['required', 'integer', 'min:1', 'max:20'],
            'units' => ['required', 'integer', 'min:1', 'max:1000'],
            'nightly_rate_minor' => ['required', 'integer', 'min:100', 'max:100000000'],
            'amenities' => ['nullable', 'array', 'max:20'],
            'amenities.*' => ['string', 'max:60'],
            'active' => ['required', 'boolean'],
        ];
    }
}
