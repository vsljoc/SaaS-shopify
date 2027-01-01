<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\SiteProduct;
use App\Models\Tenant\Customer;
use App\Models\Tenant\WishlistItem;
use App\Services\StorefrontContext;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/** What a shopper saved for later. Who is not signed in signs in first, and the product is saved then. */
final class WishlistController extends Controller
{
    private const WAITING = 'wishlist.waiting';

    public const MOST = 100;

    public function __construct(private readonly StorefrontContext $storefront) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        if (! $customer) {
            $request->session()->put('url.intended', route('storefront.wishlist'));

            return redirect()->route('storefront.login');
        }
        if (($waiting = $request->session()->pull(self::WAITING)) !== null) {
            $this->save($customer, (int) $waiting);
        }
        $products = WishlistItem::query()->where('customer_id', $customer->id)->latest('id')->with('product')->get()->pluck('product')->filter(fn (?SiteProduct $p): bool => $p?->status === 'published');

        return response()->view('storefront.account.wishlist', $this->storefront->branding() + ['customer' => $customer, 'products' => $products->map(fn (SiteProduct $p): array => [
            'id' => $p->id, 'name' => $p->name, 'url' => url('/products/'.$p->slug), 'price' => Money::format($p->price_minor), 'in_stock' => $p->stock_quantity > 0,
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = (int) $request->validate(['product_id' => ['required', 'integer', 'min:1']])['product_id'];
        $customer = Auth::guard('storefront')->user();
        if (! $customer) {
            $request->session()->put(self::WAITING, $id);

            return $this->index($request);
        }

        return back()->with('success', $this->save($customer, $id) ? 'Saved for later. You find it in your account.' : 'You saved as many products as an account can hold. Remove one first.');
    }

    public function destroy(int $productId): RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        abort_unless($customer !== null, 404);
        WishlistItem::query()->where('customer_id', $customer->id)->where('product_id', $productId)->delete();

        return back()->with('success', 'Removed from your saved products.');
    }

    private function save(Customer $customer, int $productId): bool
    {
        if (! SiteProduct::query()->whereKey($productId)->where('status', 'published')->exists()) {
            abort(404);
        }
        if (WishlistItem::query()->where('customer_id', $customer->id)->count() >= self::MOST) {
            return false;
        }
        WishlistItem::query()->insertOrIgnore(['customer_id' => $customer->id, 'product_id' => $productId, 'created_at' => now(), 'updated_at' => now()]);

        return true;
    }
}
