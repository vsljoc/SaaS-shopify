<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\SiteBusiness;
use App\Site\Policies;
use App\Support\Clock;
use App\Support\Gst;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "Business details" of a site: who runs it, its time zone, GST, and the legal pages made from that. */
final class SiteBusinessController extends Controller
{
    public function __construct(private readonly SiteBusiness $business) {}

    public function edit(string $tenantId): View
    {
        $site = $this->site($tenantId);
        $who = $this->business->of($site);

        return view('sites.business', [
            'site' => $site, 'who' => $who, 'store' => $site->site_type === 'ecommerce', 'missing' => Policies::missing($who), 'zone' => Clock::of($site),
            'pages' => array_diff_key(Policies::TITLES, $site->site_type === 'ecommerce' ? [] : ['shipping-policy' => 1]),
        ]);
    }

    public function update(Request $r, string $tenantId): RedirectResponse
    {
        $site = $this->site($tenantId);
        $r->merge(['gstin' => strtoupper(trim((string) $r->input('gstin'))) ?: null]);
        $store = $site->site_type === 'ecommerce';
        $days = $store ? ['required', 'integer', 'between:0,90'] : ['exclude'];
        $given = $r->validate([
            'legal_name' => ['required', 'string', 'max:120'], 'address' => ['required', 'string', 'max:300'], 'city' => ['nullable', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'], 'phone' => ['required', 'string', 'regex:/^[+0-9][0-9 ()-]{6,19}$/'], 'hours' => ['nullable', 'string', 'max:120'],
            'officer' => ['nullable', 'string', 'max:120'], 'timezone' => ['required', Rule::in(\DateTimeZone::listIdentifiers())],
            'gst_on' => $store ? ['boolean'] : ['exclude'], 'gst_rate' => $store ? ['required', Rule::in(Gst::RATES)] : ['exclude'],
            'gstin' => [Rule::requiredIf($store && $r->boolean('gst_on')), 'nullable', 'regex:'.Gst::GSTIN],
            'return_days' => $days, 'dispatch_days' => $days, 'delivery_days' => $days, 'return_paid_by' => $store ? ['required', 'in:buyer,seller'] : ['exclude'],
        ], ['phone.regex' => 'Enter a phone number, like +91 98765 43210.', 'gstin.regex' => 'A GSTIN has 15 letters and digits, like 27ABCDE1234F1Z5.', 'gstin.required' => 'Enter your GSTIN, or switch GST off.']);
        $zone = $given['timezone'];
        unset($given['timezone']);
        $this->business->save($r->user(), $site, $given, $zone);

        return back()->with('status', 'Saved. Your legal pages use these details now.');
    }

    private function site(string $tenantId): Tenant
    {
        $site = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $site);

        return $site;
    }
}
