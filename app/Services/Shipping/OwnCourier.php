<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Models\Tenant;
use App\Models\User;
use App\Platform\CourierCatalog;
use App\Repositories\PlatformSettingsRepository;
use App\Services\Shipping\Carriers\BharatShip;
use App\Services\Shipping\Carriers\Consignment;
use App\Services\Shipping\Carriers\CourierFailed;
use App\Services\WalletService;
use App\Shipping\ParcelStates as S;
use App\Support\Money;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * The platform's own courier: its account, what sellers pay, and the money around each parcel. The courier bills the
 * platform, so a seller always pays first: the price and the return are taken from the wallet before anything is booked.
 * The return money goes back when the parcel is delivered. Cash a courier collected reaches the seller's wallet only
 * after the platform owner says it arrived.
 */
final class OwnCourier
{
    public const LOGIN = 'own_courier';

    public const TOKEN = 'own_courier_token';

    public const PRICES = 'own_courier_prices';

    public const COD = 'parcels.bharatship-cod';

    public function __construct(private readonly PlatformSettingsRepository $settings, private readonly WalletService $wallet, private readonly ShipFees $fees, private readonly ParcelLog $log) {}

    // ---- The account ----------------------------------------------------------------------------------

    /** @return array{email: string, password: string}|null */
    public function login(): ?array
    {
        $saved = self::open($this->settings->read(self::LOGIN)['secret'] ?? null);

        return filled($saved['email'] ?? null) && filled($saved['password'] ?? null) ? ['email' => $saved['email'], 'password' => $saved['password']] : null;
    }

    /** What is wrong with it, or null. */
    public function trouble(): ?string
    {
        return $this->login() === null ? 'BharatShip is not set up yet.' : ($this->settings->read(self::LOGIN)['trouble'] ?? null);
    }

    public function ready(): bool
    {
        return $this->trouble() === null;
    }

    /** Tried first, then saved. An empty password keeps the one that is there. */
    public function connect(string $email, string $password, int $by): void
    {
        $was = $this->login();
        $password = $password !== '' ? $password : ($was !== null && $was['email'] === $email ? $was['password'] : throw ValidationException::withMessages(['password' => 'Enter the password of this account.']));
        try {
            $token = app(BharatShip::class)->signIn($email, $password);
        } catch (CourierFailed $e) {
            throw ValidationException::withMessages(['password' => $e->why === CourierFailed::KEYS ? 'BharatShip did not accept this email and password.' : str_ireplace($password, '•••', $e->getMessage())]);
        }
        $this->settings->write(self::LOGIN, ['secret' => Crypt::encryptString(json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR))], $by);
        $this->keepToken($token);
        Parcel::query()->where('courier', CourierCatalog::OURS)->whereIn('state', S::MOVING)->update(['next_at' => now(), 'failures' => 0]);
    }

    /** The courier refuses the account: nothing new is taken until the owner enters it again. */
    public function broken(): void
    {
        $saved = $this->settings->read(self::LOGIN);
        $saved === [] || $this->settings->write(self::LOGIN, ['trouble' => 'BharatShip does not accept the sign-in details any more.'] + $saved, null);
    }

    public function token(): ?string
    {
        $saved = self::open($this->settings->read(self::TOKEN)['secret'] ?? null);

        return ($saved['until'] ?? 0) > time() ? $saved['token'] : null;
    }

    public function keepToken(string $token): void
    {
        $this->settings->write(self::TOKEN, ['secret' => Crypt::encryptString(json_encode(['token' => $token, 'until' => time() + 30 * 86400], JSON_THROW_ON_ERROR))], null);
    }

    /** Never to be seen in a message. @return list<string> */
    public function secrets(): array
    {
        return array_values(array_filter([...array_values($this->login() ?? []), (string) $this->token()]));
    }

    private static function open(mixed $secret): array
    {
        try {
            return is_string($secret) ? (array) json_decode(Crypt::decryptString($secret), true) : [];
        } catch (DecryptException) {
            return [];
        }
    }

    // ---- Prices ---------------------------------------------------------------------------------------

    /** Percent are hundredths: 1250 is 12.5%. @return array{percent: int, fixed: int, back: int} */
    public function standard(): array
    {
        $saved = $this->settings->read(self::PRICES);

        return ['percent' => max(0, (int) ($saved['percent'] ?? 0)), 'fixed' => max(0, (int) ($saved['fixed_minor'] ?? 0)), 'back' => max(0, (int) ($saved['back'] ?? 10000))];
    }

    public function savePrices(int $percent, int $fixed, int $back, int $by): void
    {
        $this->settings->write(self::PRICES, ['percent' => $percent, 'fixed_minor' => $fixed, 'back' => $back], $by);
    }

    /** @return array{percent: int, fixed: int, back: int} */
    public function of(?int $userId): array
    {
        $own = $userId === null ? null : $this->fees->db()->table('ship_terms')->where('user_id', $userId)->first(['ours_percent', 'ours_fixed_minor']);
        $standard = $this->standard();

        return ['percent' => (int) ($own->ours_percent ?? $standard['percent']), 'fixed' => (int) ($own->ours_fixed_minor ?? $standard['fixed']), 'back' => $standard['back']];
    }

    /** Never below what the courier charges us. */
    public static function price(int $cost, array $terms): int
    {
        return $cost + intdiv($cost * $terms['percent'] + 9999, 10000) + $terms['fixed'];
    }

    /** @return list<array{id: string, name: string, days: ?string, cost: int, price: int, hold: int}> cheapest first */
    public function offers(CourierAccount $account, Consignment $c, BharatShip $carrier): array
    {
        $terms = $this->of(Tenant::query()->whereKey($account->tenant_id)->value('owner_id'));

        return array_map(static fn (array $o): array => ['id' => $o['id'], 'name' => $o['name'], 'days' => $o['days'], 'cost' => $o['minor'], 'price' => self::price($o['minor'], $terms), 'hold' => intdiv($o['minor'] * $terms['back'] + 9999, 10000)], $carrier->costs($account, $c));
    }

    /** "code.air.6400", as the form sends it: the service and the price that was shown. @return array{0: ?string, 1: ?int} */
    public static function chosen(?string $option): array
    {
        return preg_match('/^([A-Za-z0-9_\-]{1,30}\.(?:air|surface))\.([0-9]{1,9})$/', (string) $option, $m) === 1 ? [$m[1], (int) $m[2]] : [null, null];
    }

    // ---- The money of one parcel ----------------------------------------------------------------------

    /** Asks for today's price and takes it, before the booking. Once: a second try of the same parcel pays nothing again. */
    public function charge(Parcel $parcel, Consignment $c): void
    {
        if ($parcel->fee_state === Parcel::FEE_PAID) {
            return;
        }
        $offers = $this->offers($parcel->account, $c, app(BharatShip::class));
        $offer = $parcel->option === null ? $offers[0] : collect($offers)->firstWhere('id', $parcel->option);
        if ($offer === null) {
            throw CourierFailed::refused('The courier you chose does not take this parcel now. Check the prices again.');
        }
        if ($parcel->agreed_minor !== null && $offer['price'] > $parcel->agreed_minor) {
            throw CourierFailed::refused('The price is '.Money::format($offer['price']).' now, not '.Money::format($parcel->agreed_minor).'. Check the prices again.');
        }
        $this->fees->db()->transaction(function () use ($parcel, $offer): void {
            $wallet = $this->wallet->lock((int) $parcel->payer_id);
            $credit = $this->fees->of($parcel->payer_id)['credit'];
            $need = $offer['price'] + $offer['hold'];
            $has = $this->wallet->spendable($wallet, $credit);
            if ($need > $has) {
                throw ValidationException::withMessages(['wallet' => 'This needs '.Money::format($need).' in the wallet: '.Money::format($offer['price']).' for the delivery and '.Money::format($offer['hold']).' held for a return. There is '.Money::format($has).' to spend.']);
            }
            $this->wallet->move($wallet, -$offer['price'], ShipFees::SHIP, $parcel->uid, $credit);
            $offer['hold'] > 0 && $this->wallet->move($wallet, -$offer['hold'], ShipFees::HOLD, $parcel->uid, $credit);
            $parcel->update(['option' => $offer['id'], 'carrier' => (string) preg_replace('/ by (air|road)$/', '', $offer['name']), 'fee_minor' => $offer['price'], 'fee_state' => Parcel::FEE_PAID, 'cost_minor' => $offer['cost'],
                'hold_minor' => $offer['hold'], 'hold_state' => $offer['hold'] > 0 ? Parcel::HELD : 'none']);
        });
        $this->log->add($parcel, ParcelLog::MONEY, Money::format($offer['price']).' for '.$offer['name'].' taken from the wallet', $offer['hold'] > 0 ? Money::format($offer['hold']).' more is held in case it comes back. You get it back when the parcel is delivered.' : null);
    }

    /** A finished parcel: the return money goes back or is used, and collected cash waits for the owner. Safe to repeat. */
    public function settle(Parcel $parcel): void
    {
        $back = $this->fees->db()->transaction(function () use ($parcel): int {
            $now = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);
            $back = 0;
            if ($now->hold_state === Parcel::HELD && in_array($now->state, [S::DELIVERED, S::LOST, S::CANCELLED], true)) {
                $this->wallet->move($this->wallet->lock((int) $now->payer_id), $back = $now->hold_minor, ShipFees::HOLD_BACK, $now->uid);
                $now->hold_state = 'back';
            } elseif ($now->hold_state === Parcel::HELD && $now->state === S::RETURNED) {
                $now->hold_state = 'kept';
            }
            if ($now->state === S::DELIVERED && $now->cod_minor > 0 && $now->cash_state === 'none') {
                $now->cash_state = Parcel::CASH_DUE;
            }
            $now->save();

            return $back;
        });
        $parcel->refresh();
        $back > 0 && $this->log->add($parcel, ParcelLog::MONEY, Money::format($back).' held for a return is back in the wallet');
    }

    /** Finished parcels whose money could not be settled at once. */
    public function settleRest(): int
    {
        return Parcel::query()->where('courier', CourierCatalog::OURS)->where(fn ($q) => $q
            ->where(fn ($h) => $h->where('hold_state', Parcel::HELD)->whereIn('state', [S::DELIVERED, S::LOST, S::CANCELLED, S::RETURNED]))
            ->orWhere(fn ($c) => $c->where('state', S::DELIVERED)->where('cod_minor', '>', 0)->where('cash_state', 'none')))->limit(500)->get()->each(fn (Parcel $p) => $this->settle($p))->count();
    }

    /** The courier paid the platform what it collected: it goes into the sellers' wallets, each parcel once. @param list<int> $ids */
    public function payCash(array $ids, User $by): array
    {
        $paid = 0;
        $sum = 0;
        foreach (array_unique($ids) as $id) {
            $minor = $this->fees->db()->transaction(function () use ($id): int {
                $p = Parcel::query()->lockForUpdate()->find($id);
                if ($p === null || $p->cash_state !== Parcel::CASH_DUE || $p->payer_id === null) {
                    return 0;
                }
                $this->wallet->move($this->wallet->lock($p->payer_id), $p->cod_minor, ShipFees::CASH, $p->uid);
                $p->update(['cash_state' => 'paid', 'cash_paid_at' => now()]);

                return $p->cod_minor;
            });
            if ($minor > 0) {
                $paid++;
                $sum += $minor;
                $this->log->add(Parcel::query()->find($id), ParcelLog::MONEY, 'Cash of '.Money::format($minor).' put into the wallet', who: $by->name);
            }
        }

        return [$paid, $sum];
    }

    /** More to pay (extra weight) or money back, decided by the platform owner. $once makes a second press do nothing. */
    public function correct(Parcel $parcel, int $minor, string $why, string $once, User $by): void
    {
        try {
            $this->fees->db()->transaction(function () use ($parcel, $minor, $once): void {
                $now = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);
                $wallet = $this->wallet->lock((int) $now->payer_id);
                $credit = $this->fees->of($now->payer_id)['credit'];
                $has = $this->wallet->spendable($wallet, $credit);
                if ($minor > $has) {
                    throw ValidationException::withMessages(['amount' => 'This wallet has only '.Money::format($has).' to spend. Ask the customer to add money, or give them a limit below zero.']);
                }
                $this->wallet->move($wallet, -$minor, ShipFees::CORRECTION, $once, $credit);
                $now->update(['fixed_minor' => $now->fixed_minor + $minor]);
            });
        } catch (UniqueConstraintViolationException) {
            return;
        }
        $this->log->add($parcel, ParcelLog::MONEY, Money::format(abs($minor)).($minor > 0 ? ' more taken from the wallet' : ' put back into the wallet'), $why, $minor > 0 ? 'warn' : 'info');
    }
}
