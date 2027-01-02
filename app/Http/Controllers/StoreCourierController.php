<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SaveCourierRequest;
use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Models\Tenant;
use App\Platform\CourierCatalog;
use App\Services\Shipping\CourierDesk;
use App\Services\SiteBusiness;
use App\Shipping\IndianStates;
use App\Shipping\ParcelStates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Store → Courier accounts: the seller's own accounts with couriers. */
final class StoreCourierController extends Controller
{
    public function __construct(private readonly CourierDesk $desk) {}

    public function index(string $tenantId): View
    {
        $site = $this->site($tenantId);
        $accounts = $this->desk->of($site);

        return view('admin.couriers.index', ['tenant' => $site, 'accounts' => $accounts, 'open' => $this->desk->open(),
            'moving' => Parcel::query()->whereIn('account_id', $accounts->modelKeys())->live()->whereNotIn('state', ParcelStates::CLOSED)->selectRaw('account_id, count(*) as n')->groupBy('account_id')->pluck('n', 'account_id')]);
    }

    public function create(string $tenantId, string $courier, SiteBusiness $business): View
    {
        $site = $this->site($tenantId);
        abort_unless(isset($this->desk->open()[$courier]), 404);
        $b = $business->of($site);
        // The last account knows the pickup address already; else the business details do.
        $pickup = $this->desk->of($site)->last()?->setting('pickup') ?? ['name' => $site->store_name, 'phone' => '', 'email' => $b['email'] ?? '', 'address' => $b['address'] ?? '', 'city' => $b['city'] ?? '', 'state' => '', 'pincode' => ''];

        return view('admin.couriers.form', ['tenant' => $site, 'key' => $courier, 'courier' => CourierCatalog::find($courier), 'account' => null, 'pickup' => $pickup, 'states' => IndianStates::LIST, 'places' => []]);
    }

    public function store(SaveCourierRequest $r, string $tenantId, string $courier): RedirectResponse
    {
        $site = $this->site($tenantId);
        abort_unless(isset($this->desk->open()[$courier]), 404);
        $account = $this->desk->connect($r->user(), $site, $courier, $r->validated());

        return redirect()->route('admin.couriers.edit', [$site->id, $account->id])->with('status', $account->status === CourierAccount::SETUP ? $account->name.' is connected. Choose the pickup place now.' : $account->name.' is connected. You can send orders with it.');
    }

    public function edit(string $tenantId, int $account): View
    {
        $site = $this->site($tenantId);
        $account = $this->desk->find($site, $account);
        $places = [];
        $trouble = null;
        if ($account->status !== CourierAccount::PROBLEM) {
            try {
                $places = $this->desk->places($account);
            } catch (ValidationException $e) {
                $trouble = $e->validator->errors()->first();
            }
        }

        return view('admin.couriers.form', ['tenant' => $site, 'key' => $account->courier, 'courier' => CourierCatalog::find($account->courier), 'account' => $account, 'pickup' => $account->setting('pickup', []), 'states' => IndianStates::LIST, 'places' => $places, 'trouble' => $trouble]);
    }

    public function update(SaveCourierRequest $r, string $tenantId, int $account): RedirectResponse
    {
        $site = $this->site($tenantId);
        $account = $this->desk->change($this->desk->find($site, $account), $r->validated());

        return redirect()->route('admin.couriers.edit', [$site->id, $account->id])->with('status', $account->isOurs() ? 'Saved. Parcels are picked up there from now on.' : 'Saved. The keys of '.$account->name.' work.');
    }

    public function place(Request $r, string $tenantId, int $account): RedirectResponse
    {
        $site = $this->site($tenantId);
        $account = $this->desk->find($site, $account);
        $this->desk->choosePlace($account, $r->validate(['place' => ['required', 'string', 'max:120']], ['place.*' => 'Choose a pickup place.'])['place']);

        return redirect()->route('admin.couriers.edit', [$site->id, $account->id])->with('status', 'Parcels of '.$account->name.' are picked up there from now on.');
    }

    public function pause(Request $r, string $tenantId, int $account): RedirectResponse
    {
        $site = $this->site($tenantId);
        $account = $this->desk->find($site, $account);
        $this->desk->pause($account, $r->boolean('on'));

        return back()->with('status', $account->status === CourierAccount::PAUSED ? $account->name.' is paused. Parcels on their way are still followed.' : $account->name.' can be used again.');
    }

    public function destroy(string $tenantId, int $account): RedirectResponse
    {
        $site = $this->site($tenantId);
        $account = $this->desk->find($site, $account);
        $this->desk->disconnect($account);

        return redirect()->route('admin.couriers.index', $site->id)->with('status', $account->name.($account->isOurs() ? ' is not used any more.' : ' is disconnected and its keys are deleted here.'));
    }

    private function site(string $id): Tenant
    {
        $site = Tenant::query()->findOrFail($id);
        Gate::authorize('manage', $site);
        abort_unless($site->site_type === 'ecommerce', 404);

        return $site;
    }
}
