<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\HotelBookingService;
use Illuminate\Foundation\Http\FormRequest;

class HotelBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return tenancy()->initialized && HotelBookingService::isHotelSite(tenancy()->tenant);
    }

    public function rules(): array
    {
        return [
            'hotel_room_type_id' => ['required', 'integer', 'min:1'],
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['required', 'integer', 'min:1', 'max:20'],
            'guest_name' => ['required', 'string', 'min:2', 'max:120'],
            'guest_email' => ['required', 'email:rfc', 'max:255'],
        ];
    }
}
