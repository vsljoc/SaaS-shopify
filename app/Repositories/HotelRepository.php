<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\HotelBooking;
use App\Models\HotelLocation;
use App\Models\HotelRoomType;
use App\Models\Tenant;
use App\Support\TenantScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HotelRepository
{
    public function palette(Tenant $site): string
    {
        return TenantScope::run($site, function () use ($site): string {
            $value = DB::connection('tenant')->table('site_settings')->where('key', 'hotel_palette')->value('value');
            $palette = is_string($value) ? json_decode($value, true) : $value;

            return is_string($palette) ? $palette : ($site->template_key === 'hotel-house-of-noor' ? 'amber' : 'gold');
        });
    }

    public function setPalette(Tenant $site, string $palette): void
    {
        TenantScope::run($site, fn () => DB::connection('tenant')->table('site_settings')->updateOrInsert(
            ['key' => 'hotel_palette'], ['value' => json_encode($palette, JSON_THROW_ON_ERROR)],
        ));
    }

    public function locations(Tenant $site, bool $public = false): Collection
    {
        return TenantScope::run($site, fn () => HotelLocation::query()
            ->when($public, fn ($q) => $q->where('active', true))
            ->with(['rooms' => fn ($q) => $public ? $q->where('active', true) : $q])
            ->orderBy('id')->get());
    }

    public function bookings(Tenant $site): Collection
    {
        return TenantScope::run($site, fn () => HotelBooking::query()
            ->with('room.location')->orderByRaw("case status when 'pending' then 0 else 1 end")
            ->orderByDesc('created_at')->limit(100)->get());
    }

    public function saveLocation(Tenant $site, array $data, ?int $id = null): HotelLocation
    {
        return TenantScope::run($site, function () use ($data, $id): HotelLocation {
            $location = $id ? HotelLocation::query()->findOrFail($id) : new HotelLocation();
            $slug = Str::slug($data['name']);
            if ($slug === '' || HotelLocation::query()->where('slug', $slug)->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                throw ValidationException::withMessages(['name' => 'Choose a unique location name using letters or numbers.']);
            }
            $location->fill($data + ['slug' => $slug]);
            $location->slug = $slug;
            $location->save();

            return $location;
        });
    }

    public function saveRoom(Tenant $site, array $data, ?int $id = null): HotelRoomType
    {
        return TenantScope::run($site, function () use ($data, $id): HotelRoomType {
            HotelLocation::query()->findOrFail($data['hotel_location_id']);
            $room = $id ? HotelRoomType::query()->findOrFail($id) : new HotelRoomType();
            $room->fill($data);
            $room->save();

            return $room;
        });
    }

    public function setInventory(Tenant $site, int $roomId, array $data): void
    {
        TenantScope::run($site, function () use ($roomId, $data): void {
            $room = HotelRoomType::query()->findOrFail($roomId);
            if ($data['available_units'] > $room->units) {
                throw ValidationException::withMessages(['available_units' => 'Cannot exceed this room type\'s total units.']);
            }
            DB::connection('tenant')->table('hotel_inventory_days')->updateOrInsert(
                ['hotel_room_type_id' => $roomId, 'stay_date' => $data['stay_date']],
                ['available_units' => $data['available_units'], 'nightly_rate_minor' => $data['nightly_rate_minor'] ?? null],
            );
        });
    }

    public function room(int $id): HotelRoomType
    {
        return HotelRoomType::query()->with('location')->findOrFail($id);
    }
}
