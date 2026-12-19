<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\HotelBookingRequest;
use App\Models\Tenant;
use App\Repositories\SiteThemeRepository;
use App\Repositories\SiteCustomCodeRepository;
use App\Models\Tenant\SitePage;
use App\Services\HotelBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HotelPublicController extends Controller
{
    public function __construct(
        private readonly HotelBookingService $hotels,
        private readonly SiteThemeRepository $themes,
    ) {}

    public function home(Request $request): Response
    {
        return $this->render($request, tenancy()->tenant);
    }

    public function render(Request $request, Tenant $site): Response
    {
        abort_unless(HotelBookingService::isHotelSite($site) && $this->themes->isLive($site), 404);
        $filters = $request->validate([
            'location' => ['nullable', 'string', 'max:110'],
            'check_in' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'required_with:check_out'],
            'check_out' => ['nullable', 'date_format:Y-m-d', 'after:check_in', 'required_with:check_in'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:20'],
            'max_price' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'amenity' => ['nullable', 'string', 'max:60'],
        ]);
        $data = $this->hotels->search($site, $filters);
        $homePageId = SitePage::query()->where('kind', SitePage::KIND_HOME)->value('id');
        $customCode = app(SiteCustomCodeRepository::class)->published($site, $homePageId);

        return response()->view('sites.hotel-public', $data + ['site' => $site, 'filters' => $filters, 'preview' => false, 'palette' => $this->hotels->palette($site), 'homePageId' => $homePageId, 'customCode' => $customCode]);
    }

    public function booking(HotelBookingRequest $request): RedirectResponse
    {
        $booking = $this->hotels->request(tenancy()->tenant, $request->validated());

        return redirect()->route('public.home')->with('hotel_booking_status', 'Request '.$booking->code.' received. The hotel will email you after reviewing it.');
    }
}
