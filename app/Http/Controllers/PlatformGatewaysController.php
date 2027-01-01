<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PlatformGatewayRequest;
use App\Payments\GatewayException;
use App\Payments\Gateways;
use App\Services\Billing\PlatformGateways;
use App\Services\Billing\WalletBilling;
use App\Services\Company;
use App\Site\Policies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Platform console → Payment gateways: our own payment accounts, and what they want to see on our website. */
final class PlatformGatewaysController extends Controller
{
    public function __construct(private readonly PlatformGateways $gateways, private readonly Company $company) {}

    public function index(WalletBilling $billing): View
    {
        return view('platform.gateways', [
            'providers' => $this->gateways->overview(), 'who' => $this->company->details(), 'live' => app()->environment('production'), 'checks' => $this->checks($billing),
        ]);
    }

    public function update(PlatformGatewayRequest $r, string $provider): RedirectResponse
    {
        try {
            $row = $this->gateways->save($r->user(), $provider, $r->validated());
        } catch (ValidationException $invalid) {
            return redirect()->to(route('platform.gateways').'#'.$provider.'-h')->withErrors($invalid->errors(), $provider)->withInput($r->except(Gateways::SECRETS));
        }

        return redirect()->to(route('platform.gateways').'#'.$provider.'-h')->with('status', Gateways::label($provider).' is saved: '.($row->is_active ? 'on' : 'off').', '.($row->is_test_mode ? 'test' : 'live').' mode.');
    }

    public function check(string $provider): RedirectResponse
    {
        $back = redirect()->to(route('platform.gateways').'#'.$provider.'-h');
        try {
            $this->gateways->gateway($provider)->check();
        } catch (GatewayException $refused) {
            return $back->withErrors(['api_key' => $refused->getMessage()], $provider);
        }

        return $back->with('status', Gateways::label($provider).' accepts your keys.');
    }

    public function company(Request $r): RedirectResponse
    {
        $r->merge(['gstin' => strtoupper(trim((string) $r->input('gstin'))) ?: null]);
        $given = $r->validateWithBag('company', [
            'legal_name' => ['required', 'string', 'max:120'], 'address' => ['required', 'string', 'max:300'], 'city' => ['nullable', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'], 'phone' => ['required', 'string', 'regex:/^[+0-9][0-9 ()-]{6,19}$/'], 'hours' => ['nullable', 'string', 'max:120'],
            'gstin' => ['nullable', 'regex:'.\App\Support\Gst::GSTIN], 'officer' => ['nullable', 'string', 'max:120'], 'story' => ['nullable', 'string', 'max:400'], 'refund_days' => ['required', 'integer', 'between:0,90'],
        ], ['phone.regex' => 'Enter a phone number, like +91 98765 43210.', 'gstin.regex' => 'A GSTIN has 15 letters and digits, like 27ABCDE1234F1Z5.']);
        $this->company->save($given, (int) $r->user()->id);

        return redirect()->to(route('platform.gateways').'#ready-h')->with('status', 'Saved. Your legal pages are live; read them once.');
    }

    /** @return list<array{ok: bool, text: string, url: ?string, hint: ?string}> */
    private function checks(WalletBilling $billing): array
    {
        $missing = Policies::missing($this->company->details());
        $address = rtrim((string) config('app.url'), '/');
        $list = [
            ['ok' => str_starts_with($address, 'https://') && ! str_contains($address, 'localhost'), 'text' => 'The website is open at its own https address', 'url' => null, 'hint' => 'Now: '.$address.' (APP_URL on the server)'],
            ['ok' => $missing === [], 'text' => 'Your business is named, with address, email and phone', 'url' => null, 'hint' => $missing === [] ? 'They are on every legal page.' : 'Missing below: '.implode(', ', $missing)],
        ];
        foreach (Policies::TITLES as $slug => $title) {
            $list[] = ['ok' => $missing === [], 'text' => $title, 'url' => $missing === [] ? url($slug) : null, 'hint' => 'Appears once your business details are saved'];
        }
        $plans = rescue(static fn (): bool => $billing->catalog()->isNotEmpty(), false);
        $list[] = ['ok' => $plans, 'text' => 'Products and prices in rupees', 'url' => $plans ? url('/').'#pricing' : null, 'hint' => 'Switch a plan on under Plans & add-ons'];

        return $list;
    }
}
