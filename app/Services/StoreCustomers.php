<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\CartReminder;
use App\Models\Tenant;
use App\Models\Tenant\Cart;
use App\Models\Tenant\Coupon;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\User;
use App\Repositories\StoreSettingsRepository;
use App\Support\Like;
use App\Support\Money;
use App\Support\TenantScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** The people who shop in one store: who they are, what they bought, and the carts they left. */
final class StoreCustomers
{
    public const PER_PAGE = 10;

    /** The answers to "How many orders?" in the list of customers. */
    public const ORDERED = ['none' => 'No order yet', 'once' => 'One order', 'more' => 'Two orders or more'];

    public const REMINDERS = 'cart_reminders';

    /** A cart nobody touched for this long is left behind, not just open in another tab. */
    public const LEFT_AFTER_MINUTES = 60;

    public function __construct(private readonly StoreSettingsRepository $settings, private readonly SiteMailService $mail) {}

    /** @param array{orders?: string, emails?: string} $only */
    public function customers(User $actor, Tenant $site, string $search, array $only = []): LengthAwarePaginator
    {
        return $this->in($actor, $site, fn (): LengthAwarePaginator => $this->query($search, $only)->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString());
    }

    /** @param array{orders?: string, emails?: string} $only */
    public function each(User $actor, Tenant $site, string $search, callable $do, array $only = []): void
    {
        $this->in($actor, $site, fn () => $this->query($search, $only)->lazyById(500)->each($do));
    }

    /** @return array{customer: Customer, orders: \Illuminate\Support\Collection, saved: \Illuminate\Support\Collection} */
    public function customer(User $actor, Tenant $site, int $id): array
    {
        return $this->in($actor, $site, fn (): array => [
            'customer' => $this->query('')->with('addresses')->findOrFail($id),
            'orders' => Order::query()->where('customer_id', $id)->orderByDesc('id')->limit(50)->get(),
            'saved' => \App\Models\Tenant\WishlistItem::query()->where('customer_id', $id)->with('product:id,name')->latest('id')->limit(30)->get()->pluck('product.name')->filter(),
        ]);
    }

    /** @param array{orders?: string, emails?: string} $only */
    private function query(string $search, array $only = []): Builder
    {
        $like = Like::has(mb_strtolower($search));
        $orders = fn () => Order::query()->whereColumn('orders.customer_id', 'customers.id')->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_RETURNED]);

        return Customer::query()->whereNull('deleted_at')->select('customers.*')
            ->addSelect(['orders_count' => $orders()->selectRaw('count(*)'), 'spent_minor' => $orders()->selectRaw('coalesce(sum(total_minor), 0)'), 'last_order_at' => $orders()->selectRaw('max(created_at)')])
            ->when(isset(self::ORDERED[$only['orders'] ?? '']), fn (Builder $q) => $q->where($orders()->selectRaw('count(*)'), ['none' => '=', 'once' => '=', 'more' => '>'][$only['orders']], $only['orders'] === 'none' ? 0 : 1))
            ->when(in_array($only['emails'] ?? '', ['yes', 'no'], true), fn (Builder $q) => $q->where('marketing_opt_in', $only['emails'] === 'yes'))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereRaw("lower(name) like ? escape '!'", [$like])->orWhereRaw("lower(email) like ? escape '!'", [$like])->orWhereRaw("phone like ? escape '!'", [$like])));
    }

    // ---- Carts left behind -----------------------------------------------------------------------

    /** @return array{carts: LengthAwarePaginator, guests: int, settings: array{on: bool, hours: int, coupon: string}} */
    public function carts(User $actor, Tenant $site): array
    {
        return $this->in($actor, $site, fn (): array => [
            'carts' => $this->left()->whereNotNull('customer_id')->with(['customer:id,name,email,marketing_opt_in', 'items.product:id,name'])->orderByDesc('touched')->paginate(self::PER_PAGE)->withQueryString(),
            'guests' => $this->left()->whereNull('customer_id')->count(),
            'settings' => self::settings($this->settings->readCurrentTenant(self::REMINDERS)),
        ]);
    }

    /** @param array<string, mixed> $saved @return array{on: bool, hours: int, coupon: string} */
    public static function settings(array $saved): array
    {
        return ['on' => (bool) ($saved['on'] ?? false), 'hours' => max(1, min(72, (int) ($saved['hours'] ?? 4))), 'coupon' => (string) ($saved['coupon'] ?? '')];
    }

    /** @param array{on: bool, hours: int, coupon: ?string} $given */
    public function saveReminders(User $actor, Tenant $site, array $given): void
    {
        $code = mb_strtoupper(trim((string) $given['coupon']));
        $this->in($actor, $site, function () use ($code): void {
            if ($code !== '' && ! Coupon::query()->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['coupon' => 'There is no code '.$code.'. Make it under Coupons first, or leave this empty.']);
            }
        });
        $this->settings->write($site, self::REMINDERS, ['coupon' => $code] + $given);
    }

    public function remindOne(User $actor, Tenant $site, int $cartId): void
    {
        $letter = $this->in($actor, $site, fn (): ?array => $this->claim((clone $this->mayRemind())->whereKey($cartId)->get()->first()));
        if ($letter === null) {
            throw ValidationException::withMessages(['cart' => 'This shopper can’t get a reminder: they got one already, do not want emails, or the cart is empty now.']);
        }
        $this->post($site, $letter);
    }

    /** Everybody in this store who is due. Runs outside any site. @return int how many were sent */
    public function remindDue(Tenant $site): int
    {
        $letters = TenantScope::run($site, function (): array {
            if (! Schema::connection('tenant')->hasColumn('carts', 'reminded_at')) {
                return []; // not migrated yet (sites:migrate)
            }
            $settings = self::settings($this->settings->readCurrentTenant(self::REMINDERS));
            if (! $settings['on']) {
                return [];
            }

            // Not for carts that are old: nobody should hear about last month's cart when this is switched on.
            return $this->mayRemind($settings['hours'] * 60)->whereRaw('(select max(updated_at) from cart_items where cart_items.cart_id = carts.id) > ?', [now()->subDays(7)->format('Y-m-d H:i:s')])
                ->limit(200)->get()->map($this->claim(...))->filter()->values()->all();
        });
        foreach ($letters as $letter) {
            rescue(fn () => $this->post($site, $letter));
        }

        return count($letters);
    }

    private function left(int $minutes = self::LEFT_AFTER_MINUTES): Builder
    {
        $touched = '(select max(updated_at) from cart_items where cart_items.cart_id = carts.id)';

        return Cart::query()->select('carts.*')->selectRaw($touched.' as touched')
            ->addSelect(['worth_minor' => DB::connection('tenant')->table('cart_items')->whereColumn('cart_items.cart_id', 'carts.id')->selectRaw('coalesce(sum(quantity * unit_price_minor), 0)')])
            ->whereHas('items')->whereRaw($touched.' < ?', [now()->subMinutes($minutes)->format('Y-m-d H:i:s')]);
    }

    /** Only shoppers who said yes to emails, and each cart once. */
    private function mayRemind(int $minutes = self::LEFT_AFTER_MINUTES): Builder
    {
        return $this->left($minutes)->whereNull('reminded_at')
            ->whereHas('customer', fn (Builder $q) => $q->where('marketing_opt_in', true)->whereNull('deleted_at'))->with(['customer', 'items.product:id,name,status']);
    }

    /** Marks the cart before anything is sent, so two runs at once never write twice. @return array<string, mixed>|null */
    private function claim(?Cart $cart): ?array
    {
        if ($cart === null || Cart::query()->whereKey($cart->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) !== 1) {
            return null;
        }
        $code = self::settings($this->settings->readCurrentTenant(self::REMINDERS))['coupon'];
        $coupon = $code === '' ? null : Coupon::query()->where('code', $code)->where('active', true)->first();

        return ['to' => (string) $cart->customer->email, 'name' => (string) $cart->customer->name, 'coupon' => $coupon?->code,
            'items' => $cart->items->filter(fn ($i): bool => $i->product?->status === 'published')->map(fn ($i): array => ['name' => (string) $i->product->name, 'quantity' => (int) $i->quantity, 'total' => Money::format($i->quantity * $i->unit_price_minor)])->values()->all()];
    }

    private function post(Tenant $site, array $letter): void
    {
        if ($letter['items'] === []) {
            return;
        }
        $base = rtrim($site->publicUrl('/'), '/');
        $this->mail->send($site, $letter['to'], new CartReminder((string) $site->store_name, $letter['name'], $letter['items'], $letter['coupon'], $base.'/cart', $base.'/account/settings'));
    }

    private function in(User $actor, Tenant $site, callable $do): mixed
    {
        Gate::forUser($actor)->authorize('manage', $site);
        abort_unless($site->site_type === 'ecommerce', 404);

        return TenantScope::run($site, $do);
    }
}
