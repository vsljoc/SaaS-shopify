<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\StoreShippingService;
use App\Support\Rupees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Platform console → Shipping: the Studio shipping rate card. */
class PlatformShippingController extends Controller
{
    private const MONEY = ['within_state', 'rest_of_india', 'extra_per_500g', 'free_over', 'cod_fee'];

    public function __construct(private readonly StoreShippingService $shipping) {}

    public function edit(): View
    {
        return view('platform.shipping', ['card' => $this->shipping->platformCard()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(array_map([Rupees::class, 'normalize'], $request->only(self::MONEY)));
        $money = ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/'];
        $data = $request->validate([
            'within_state' => ['required', ...array_slice($money, 1)],
            'rest_of_india' => ['required', ...array_slice($money, 1)],
            'extra_per_500g' => $money,
            'free_over' => $money,
            'cod_fee' => $money,
            'eta' => ['nullable', 'string', 'max:60'],
        ], ['*.regex' => 'Enter an amount in rupees, like 60 or 1,499.50.', '*.required' => 'Enter an amount in rupees.', 'eta.max' => 'Keep the estimate to 60 characters.']);
        $minor = static fn (mixed $v): ?int => $v === null || $v === '' ? null : Rupees::toMinor((string) $v);
        $this->shipping->savePlatformCard($request->user(), [
            'within_state_minor' => $minor($data['within_state']),
            'rest_of_india_minor' => $minor($data['rest_of_india']),
            'extra_per_500g_minor' => $minor($data['extra_per_500g'] ?? null) ?? 0,
            'free_over_minor' => $minor($data['free_over'] ?? null),
            'cod_fee_minor' => $minor($data['cod_fee'] ?? null) ?? 0,
            'eta' => (string) ($data['eta'] ?? ''),
        ]);

        return redirect()->route('platform.shipping')->with('status', 'Studio shipping rates saved. Stores using Studio shipping charge them from the next order.');
    }
}
