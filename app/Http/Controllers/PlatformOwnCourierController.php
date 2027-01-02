<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Shipping\Parcel;
use App\Models\User;
use App\Platform\CourierCatalog;
use App\Repositories\PlatformSettingsRepository;
use App\Services\Shipping\OwnCourier;
use App\Services\Shipping\Parcels;
use App\Services\ToolSwitches;
use App\Support\Money;
use App\Support\Rupees;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Platform console → Parcels: the platform's own courier account, its prices, collected cash, and what only the owner can settle. */
final class PlatformOwnCourierController extends Controller
{
    private const PERCENT = '/^[0-9]{1,3}(\.[0-9]{1,2})?$/';

    public function __construct(private readonly OwnCourier $own) {}

    public function edit(PlatformSettingsRepository $settings, ToolSwitches $tools): View
    {
        return view('platform.parcels.bharatship', ['email' => $this->own->login()['email'] ?? '', 'trouble' => $this->own->trouble(), 'terms' => $this->own->standard(), 'changed' => $settings->lastChange(OwnCourier::PRICES),
            'on' => $tools->on('parcels.'.CourierCatalog::OURS), 'cod' => $tools->on(OwnCourier::COD)]);
    }

    public function connect(Request $r): RedirectResponse
    {
        $d = $r->validate(['email' => ['required', 'email', 'max:190'], 'password' => ['nullable', 'string', 'max:200']], ['email.*' => 'Enter the email address of your BharatShip account.', 'password.*' => 'Enter the password of this account.']);
        $this->own->connect($d['email'], (string) ($d['password'] ?? ''), (int) $r->user()->id);

        return redirect()->route('platform.parcels.bharatship')->with('status', 'BharatShip accepted the account. It is saved.');
    }

    public function prices(Request $r): RedirectResponse
    {
        $r->merge(['fixed' => Rupees::normalize($r->input('fixed'))]);
        $percent = ['required', 'regex:'.self::PERCENT, 'numeric', 'max:300'];
        $d = $r->validate(['percent' => $percent, 'fixed' => ['required', 'regex:'.Rupees::PATTERN], 'back' => $percent], ['percent.*' => 'Enter a percentage from 0 to 300.', 'back.*' => 'Enter a percentage from 0 to 300.', 'fixed.*' => 'Enter an amount in rupees, or 0.']);
        $this->own->savePrices(self::hundredths($d['percent']), Rupees::toMinor($d['fixed']), self::hundredths($d['back']), (int) $r->user()->id);

        return redirect()->route('platform.parcels.bharatship')->with('status', 'Saved. The new prices count from the next parcel.');
    }

    public static function hundredths(string $percent): int
    {
        return (int) round((float) $percent * 100);
    }

    public function cash(Request $r): View
    {
        $show = $r->query('show') === 'paid' ? 'paid' : 'due';
        $of = static fn () => Parcel::query()->where('courier', CourierCatalog::OURS);

        return view('platform.parcels.cash', ['show' => $show, 'due' => (int) $of()->where('cash_state', Parcel::CASH_DUE)->sum('cod_minor'), 'parcels' => $of()->with('site')->where('cash_state', $show)->orderBy($show === 'paid' ? 'cash_paid_at' : 'closed_at', $show === 'paid' ? 'desc' : 'asc')->orderBy('id')->paginate(100)->withQueryString()]);
    }

    public function payCash(Request $r): RedirectResponse
    {
        $d = $r->validate(['parcels' => ['required', 'array', 'max:100'], 'parcels.*' => ['integer', 'distinct']], ['*' => 'Tick at least one parcel.']);
        [$n, $sum] = $this->own->payCash(array_map('intval', $d['parcels']), $r->user());

        return redirect()->route('platform.parcels.cash')->with('status', $n === 0 ? 'Nothing was paid: these were settled already.' : Money::format($sum).' for '.$n.' '.($n === 1 ? 'parcel is' : 'parcels are').' in the wallets now.');
    }

    public function settle(Request $r, string $parcel, Parcels $parcels): RedirectResponse
    {
        $parcel = $this->parcel($parcel);
        $d = $r->validate(['found' => ['required', 'in:yes,no'], 'awb' => ['nullable', 'required_if:found,yes', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-]+$/']], ['found.*' => 'Say whether the parcel is there.', 'awb.*' => 'Enter its tracking number: letters, numbers and hyphens only.']);
        $parcels->settleOurs($r->user(), $parcel, $d['found'] === 'yes' ? $d['awb'] : null);

        return redirect()->route('platform.parcels.show', $parcel->uid)->with('status', $d['found'] === 'yes' ? 'Saved. We follow this parcel now.' : 'Saved. The money is back in the wallet, and the order can be sent again.');
    }

    public function correct(Request $r, string $parcel): RedirectResponse
    {
        $parcel = $this->parcel($parcel);
        $r->merge(['amount' => Rupees::normalize($r->input('amount'))]);
        $d = $r->validate(['way' => ['required', 'in:take,give'], 'amount' => ['required', 'regex:'.Rupees::PATTERN, 'numeric', 'min:0.01'], 'why' => ['required', 'string', 'min:5', 'max:200'], 'once' => ['required', 'uuid']],
            ['way.*' => 'Choose whether money is taken or given back.', 'amount.*' => 'Enter an amount in rupees.', 'why.*' => 'Say why, in 5 to 200 characters. The store sees it.', 'once.*' => 'Open this page again and try once more.']);
        abort_if($parcel->payer_id === null, 404);
        $minor = Rupees::toMinor($d['amount']);
        $this->own->correct($parcel, $d['way'] === 'take' ? $minor : -$minor, $d['why'], $d['once'], $r->user());

        return redirect()->route('platform.parcels.show', $parcel->uid)->with('status', Money::format($minor).($d['way'] === 'take' ? ' was taken from the wallet.' : ' was put back into the wallet.'));
    }

    private function parcel(string $uid): Parcel
    {
        return Parcel::query()->with('account')->where(['uid' => $uid, 'courier' => CourierCatalog::OURS])->firstOrFail();
    }
}
