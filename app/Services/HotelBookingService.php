<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\SendHotelBookingDecision;
use App\Models\HotelBooking;
use App\Models\HotelRoomType;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\HotelRepository;
use App\Support\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HotelBookingService
{
    public const TEMPLATE_KEYS = ['hotel-grand-atlas', 'hotel-house-of-noor'];

    public function __construct(private readonly HotelRepository $hotels, private readonly \App\Repositories\SiteThemeRepository $themes) {}

    public static function isHotelSite(Tenant $site): bool
    {
        return $site->site_type === 'dynamic_website'
            && in_array((string) $site->template_key, self::TEMPLATE_KEYS, true);
    }

    /** Did the owner choose their own home page from the editor? The rooms are at /stays then. Inside the site's tenant context. */
    public static function ownHome(): bool
    {
        return (bool) (app(\App\Repositories\StoreSettingsRepository::class)->readCurrentTenant('hotel_home')['own'] ?? false);
    }

    public function setHome(User $actor, Tenant $site, bool $own): void
    {
        $this->ensureManager($actor, $site);
        app(\App\Repositories\StoreSettingsRepository::class)->write($site, 'hotel_home', ['own' => $own]);
    }

    public function ensureManager(User $actor, Tenant $site): void
    {
        abort_unless(self::isHotelSite($site) && $actor->can('manage', $site), 404);
    }

    public function locations(User $actor, Tenant $site): \Illuminate\Database\Eloquent\Collection
    {
        $this->ensureManager($actor, $site);

        return $this->hotels->locations($site);
    }

    public function palette(Tenant $site): string
    {
        abort_unless(self::isHotelSite($site), 404);

        return $this->hotels->palette($site);
    }

    public function setPalette(User $actor, Tenant $site, string $palette): void
    {
        $this->ensureManager($actor, $site);
        $allowed = $site->template_key === 'hotel-house-of-noor'
            ? ['amber', 'forest', 'coast', 'plum'] : ['gold', 'teal', 'olive', 'orange'];
        if (! in_array($palette, $allowed, true)) {
            throw ValidationException::withMessages(['palette' => 'Choose a colour preset shown on this page.']);
        }
        $this->hotels->setPalette($site, $palette);
    }

    public function bookings(User $actor, Tenant $site): \Illuminate\Database\Eloquent\Collection
    {
        $this->ensureManager($actor, $site);

        return $this->hotels->bookings($site);
    }

    /**
     * Why a waiting request can't be approved any more, said before anybody tries.
     *
     * @param iterable<HotelBooking> $bookings
     * @return array<int, string> by booking
     */
    public function refusals(User $actor, Tenant $site, iterable $bookings): array
    {
        $this->ensureManager($actor, $site);

        return TenantScope::run($site, function () use ($bookings): array {
            $out = [];
            foreach ($bookings as $booking) {
                if ($booking->status !== 'pending') {
                    continue;
                }
                try {
                    $booking->check_in->isBefore(CarbonImmutable::today())
                        ? $out[$booking->id] = 'The first night has already passed.'
                        : $this->total(HotelRoomType::query()->with('location')->findOrFail($booking->hotel_room_type_id), $booking);
                } catch (ValidationException $failure) {
                    $out[$booking->id] = (string) collect($failure->errors())->flatten()->first();
                }
            }

            return $out;
        });
    }

    /** What the stay costs now; refuses a room that is gone or full. */
    private function total(HotelRoomType $room, HotelBooking $booking): int
    {
        if (! $room->active || ! $room->location->active) {
            throw ValidationException::withMessages(['booking' => 'This room is no longer available.']);
        }

        return $this->priceAndAvailability($room, $this->dates($booking->check_in->toDateString(), $booking->check_out->toDateString()));
    }

    public function saveLocation(User $actor, Tenant $site, array $data, ?int $id = null): void
    {
        $this->ensureManager($actor, $site);
        $this->hotels->saveLocation($site, $data, $id);
    }

    public function saveRoom(User $actor, Tenant $site, array $data, ?int $id = null): void
    {
        $this->ensureManager($actor, $site);
        $this->hotels->saveRoom($site, $data, $id);
    }

    public function setInventory(User $actor, Tenant $site, int $roomId, array $data): void
    {
        $this->ensureManager($actor, $site);
        $this->hotels->setInventory($site, $roomId, $data);
    }

    /** A pending request never reserves inventory. Approval checks again under a row lock. */
    public function request(Tenant $site, array $data): HotelBooking
    {
        abort_unless(self::isHotelSite($site) && $this->themes->isLive($site), 404);

        $booking = TenantScope::run($site, function () use ($data): HotelBooking {
            $room = $this->hotels->room((int) $data['hotel_room_type_id']);
            abort_unless($room->active && $room->location->active, 404);
            $dates = $this->dates($data['check_in'], $data['check_out']);
            if ((int) $data['guests'] > $room->capacity) {
                throw ValidationException::withMessages(['guests' => 'Choose a room that fits all guests.']);
            }
            $this->priceAndAvailability($room, $dates);

            return HotelBooking::query()->create([
                'code' => strtoupper(Str::random(12)),
                'hotel_room_type_id' => $room->id,
                'check_in' => $data['check_in'],
                'check_out' => $data['check_out'],
                'guests' => $data['guests'],
                'guest_name' => trim($data['guest_name']),
                'guest_email' => mb_strtolower(trim($data['guest_email'])),
                'status' => 'pending',
            ]);
        });
        \App\Services\Push\Alerts::site($site, 'bookings', 'Booking request for '.$site->store_name, $booking->guest_name.', '.$data['check_in'].' to '.$data['check_out'].', '.$data['guests'].' '.Str::plural('guest', (int) $data['guests']),
            \App\Services\Push\Alerts::path('sites.hotels.index', ['tenantId' => $site->getKey()]), 'hotel-'.$site->getKey().'-'.$booking->id);

        return $booking;
    }

    /** Search is scoped to the active tenant and checks every stay night. */
    public function search(Tenant $site, array $filters): array
    {
        abort_unless(self::isHotelSite($site), 404);
        return TenantScope::run($site, function () use ($site, $filters): array {
            $dates = null;
            if (! empty($filters['check_in']) && ! empty($filters['check_out'])) {
                $dates = $this->dates($filters['check_in'], $filters['check_out']);
            }
            $results = [];
            foreach ($this->hotels->locations($site, true) as $location) {
                if (! empty($filters['location']) && $filters['location'] !== $location->slug) {
                    continue;
                }
                foreach ($location->rooms as $room) {
                    if ((int) ($filters['guests'] ?? 1) > $room->capacity) {
                        continue;
                    }
                    if (isset($filters['max_price']) && $filters['max_price'] !== '' && $room->nightly_rate_minor > (int) $filters['max_price'] * 100) {
                        continue;
                    }
                    if (! empty($filters['amenity']) && ! in_array($filters['amenity'], $room->amenities ?? [], true)) {
                        continue;
                    }
                    try {
                        $total = $dates ? $this->priceAndAvailability($room, $dates) : $room->nightly_rate_minor;
                    } catch (ValidationException) {
                        continue;
                    }
                    $results[] = compact('location', 'room', 'total') + ['nights' => count($dates ?? [])];
                }
            }

            return ['locations' => $this->hotels->locations($site, true), 'results' => $results];
        });
    }

    public function decide(User $actor, Tenant $site, int $bookingId, bool $approve): HotelBooking
    {
        $this->ensureManager($actor, $site);
        $booking = TenantScope::run($site, function () use ($bookingId, $approve): HotelBooking {
            return DB::connection('tenant')->transaction(function () use ($bookingId, $approve): HotelBooking {
                $booking = HotelBooking::query()->lockForUpdate()->findOrFail($bookingId);
                if ($booking->status !== 'pending') {
                    throw ValidationException::withMessages(['booking' => 'This request was already decided.']);
                }
                $room = HotelRoomType::query()->with('location')->lockForUpdate()->findOrFail($booking->hotel_room_type_id);
                if ($approve) {
                    $booking->total_minor = $this->total($room, $booking);
                }
                $booking->status = $approve ? 'approved' : 'rejected';
                $booking->decided_at = now();
                $booking->save();

                return $booking;
            });
        });
        SendHotelBookingDecision::dispatch((string) $site->id, (int) $booking->id)->afterCommit();

        return $booking;
    }

    /** @return list<string> check-out is exclusive */
    private function dates(string $checkIn, string $checkOut): array
    {
        $start = CarbonImmutable::parse($checkIn)->startOfDay();
        $end = CarbonImmutable::parse($checkOut)->startOfDay();
        $nights = $start->diffInDays($end, false);
        if ($start->isBefore(CarbonImmutable::today()) || $nights < 1 || $nights > 30 || $start->isAfter(CarbonImmutable::today()->addYear())) {
            throw ValidationException::withMessages(['check_out' => 'Choose a future stay of 1 to 30 nights within the next year.']);
        }
        $dates = [];
        for ($date = $start; $date->isBefore($end); $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }

        return $dates;
    }

    /** Checks each stay night against inventory and approved bookings; returns total minor units. */
    private function priceAndAvailability(HotelRoomType $room, array $dates): int
    {
        $overrides = DB::connection('tenant')->table('hotel_inventory_days')
            ->where('hotel_room_type_id', $room->id)->whereIn('stay_date', $dates)->get()->keyBy('stay_date');
        $approved = HotelBooking::query()->where('hotel_room_type_id', $room->id)->where('status', 'approved')
            ->where('check_in', '<=', end($dates))->where('check_out', '>', $dates[0])->get(['check_in', 'check_out']);
        $total = 0;
        foreach ($dates as $date) {
            $capacity = (int) ($overrides[$date]->available_units ?? $room->units);
            $used = $approved->filter(fn (HotelBooking $booking) => $booking->check_in->toDateString() <= $date && $booking->check_out->toDateString() > $date)->count();
            if ($used >= $capacity) {
                throw ValidationException::withMessages(['check_in' => 'This room is unavailable for one or more selected nights.']);
            }
            $total += (int) ($overrides[$date]->nightly_rate_minor ?? $room->nightly_rate_minor);
        }

        return $total;
    }
}
