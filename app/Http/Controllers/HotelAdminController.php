<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\HotelInventoryRequest;
use App\Http\Requests\HotelLocationRequest;
use App\Http\Requests\HotelRoomRequest;
use App\Models\Tenant;
use App\Services\HotelBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HotelAdminController extends Controller
{
    public function __construct(private readonly HotelBookingService $hotels) {}

    public function index(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->hotels->ensureManager($request->user(), $site);

        return view('sites.hotels-admin', [
            'site' => $site,
            'locations' => $this->hotels->locations($request->user(), $site),
            'bookings' => $bookings = $this->hotels->bookings($request->user(), $site),
            'refusals' => $this->hotels->refusals($request->user(), $site, $bookings),
            'palette' => $this->hotels->palette($site),
            'ownHome' => \App\Support\TenantScope::run($site, HotelBookingService::ownHome(...)),
        ]);
    }

    public function palette(Request $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $palette = $request->validate(['palette' => ['required', 'string', 'max:20']])['palette'];
        $this->hotels->setPalette($request->user(), $site, $palette);

        return back()->with('status', 'Hotel colours saved.');
    }

    public function home(Request $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $own = $request->validate(['home' => ['required', 'in:ready,own']])['home'] === 'own';
        $this->hotels->setHome($request->user(), $site, $own);

        return back()->with('status', $own ? 'Visitors see your own home page from Design. Your rooms are at /stays.' : 'Visitors see the ready-made home page with your rooms.');
    }

    public function location(HotelLocationRequest $request, string $tenantId, ?int $locationId = null): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->hotels->saveLocation($request->user(), $site, $request->validated(), $locationId);

        return back()->with('status', 'Location saved.');
    }

    public function room(HotelRoomRequest $request, string $tenantId, ?int $roomId = null): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->hotels->saveRoom($request->user(), $site, $request->validated(), $roomId);

        return back()->with('status', 'Room type saved.');
    }

    public function inventory(HotelInventoryRequest $request, string $tenantId, int $roomId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->hotels->setInventory($request->user(), $site, $roomId, $request->validated());

        return back()->with('status', 'Date availability saved.');
    }

    public function decision(Request $request, string $tenantId, int $bookingId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $decision = $request->validate(['decision' => ['required', 'in:approve,reject']])['decision'];
        $this->hotels->decide($request->user(), $site, $bookingId, $decision === 'approve');

        return back()->with('status', 'Booking decision saved. Guest email queued.');
    }
}
