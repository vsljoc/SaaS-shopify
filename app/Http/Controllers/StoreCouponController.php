<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\Tenant\Coupon;
use App\Support\Rupees;
use App\Support\TenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Store → Coupons: codes shoppers enter at the checkout. */
final class StoreCouponController extends Controller
{
    public function index(string $tenantId): View
    {
        $site = $this->site($tenantId);

        return view('admin.coupons', ['tenant' => $site, 'coupons' => TenantScope::run($site, fn () => Coupon::query()->orderByDesc('active')->orderByDesc('id')->limit(500)->get()->each(fn (Coupon $c) => $c->setAttribute('uses', $c->used())))]);
    }

    public function store(Request $r, string $tenantId): RedirectResponse
    {
        $site = $this->site($tenantId);
        $given = $this->given($r);
        TenantScope::run($site, function () use ($given): void {
            $this->free($given['code'], null);
            Coupon::create($given);
        });

        return back()->with('status', $given['code'].' works at your checkout now.');
    }

    public function update(Request $r, string $tenantId, int $coupon): RedirectResponse
    {
        $site = $this->site($tenantId);
        if ($r->has('switch')) {
            $on = $r->boolean('switch');
            $code = TenantScope::run($site, function () use ($coupon, $on): string {
                $row = Coupon::query()->findOrFail($coupon);
                $row->update(['active' => $on]);

                return $row->code;
            });

            return back()->with('status', $code.' is '.($on ? 'on' : 'off').'.');
        }
        $given = $this->given($r);
        TenantScope::run($site, function () use ($given, $coupon): void {
            $this->free($given['code'], $coupon);
            Coupon::query()->findOrFail($coupon)->update($given);
        });

        return back()->with('status', $given['code'].' is saved. Orders already placed keep their discount.');
    }

    public function destroy(string $tenantId, int $coupon): RedirectResponse
    {
        TenantScope::run($this->site($tenantId), fn () => Coupon::query()->findOrFail($coupon)->delete());

        return back()->with('status', 'The code is deleted. Orders that used it keep their discount.');
    }

    private function free(string $code, ?int $but): void
    {
        if (Coupon::query()->where('code', $code)->when($but, fn ($q) => $q->whereKeyNot($but))->exists()) {
            throw ValidationException::withMessages(['code' => 'You already have a code called '.$code.'.']);
        }
    }

    /** @return array<string, mixed> */
    private function given(Request $r): array
    {
        $r->merge(['code' => Coupon::plain((string) $r->input('code'))]);
        $r->merge(array_map(Rupees::normalize(...), $r->only(['amount', 'max', 'min_order'])));
        $money = ['nullable', 'string', 'regex:'.Rupees::PATTERN];
        $d = $r->validate([
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_-]{3,30}$/'], 'kind' => ['required', Rule::in(array_keys(Coupon::KINDS))],
            'percent' => ['required_if:kind,percent', 'nullable', 'integer', 'between:1,100'], 'amount' => ['required_if:kind,amount', ...$money], 'max' => $money, 'min_order' => $money,
            'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d', ...(filled($r->input('starts_on')) ? ['after_or_equal:starts_on'] : [])],
            'max_uses' => ['nullable', 'integer', 'between:1,1000000'], 'once_each' => ['boolean'],
        ], ['code.regex' => 'Use 3 to 30 letters, digits, - or _.', 'percent.required_if' => 'Enter how many percent.', 'amount.required_if' => 'Enter how much.', 'ends_on.after_or_equal' => 'The last day can’t be before the first.', '*.regex' => 'Enter an amount in rupees, like 250 or 249.50.']);
        $minor = static fn (string $k): ?int => filled($d[$k] ?? null) ? Rupees::toMinor((string) $d[$k]) : null;

        return [
            'code' => $d['code'], 'kind' => $d['kind'], 'value' => match ($d['kind']) { 'percent' => (int) $d['percent'], 'amount' => (int) $minor('amount'), default => 0 },
            'max_minor' => $d['kind'] === 'percent' ? $minor('max') : null, 'min_order_minor' => $minor('min_order') ?? 0, 'starts_on' => $d['starts_on'] ?? null, 'ends_on' => $d['ends_on'] ?? null,
            'max_uses' => $d['max_uses'] ?? null, 'once_each' => $r->boolean('once_each'),
        ];
    }

    private function site(string $tenantId): Tenant
    {
        $site = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $site);
        abort_unless($site->site_type === 'ecommerce', 404);

        return $site;
    }
}
