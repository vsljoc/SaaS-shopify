<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Models\Shipping\Parcel;
use App\Shipping\ParcelStates;
use App\Support\Clock;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** The filters of the parcel lists, for one store and for the platform. */
final class ParcelFinder
{
    public const RULES = ['q' => ['nullable', 'string', 'max:80'], 'show' => ['nullable', 'string', 'max:20'], 'courier' => ['nullable', 'string', 'max:20'], 'pay' => ['nullable', 'string', 'max:10'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']];

    /** What was asked for; what makes no sense is left out. @return array<string, string> */
    public static function asked(Request $r): array
    {
        $rules = self::RULES;
        $rules['show'][] = Rule::in([...array_keys(ParcelStates::GROUPS), ...array_keys(ParcelStates::LIST)]);
        $rules['courier'][] = Rule::in(array_keys(\App\Platform\CourierCatalog::all()));
        $rules['pay'][] = Rule::in(['cod', 'prepaid']);

        return array_filter(validator($r->query(), $rules)->valid() === [] ? [] : array_intersect_key(validator($r->query(), $rules)->valid(), $rules), static fn ($v): bool => is_string($v) && $v !== '');
    }

    /** @param array<string, string> $f */
    public static function apply(Builder $parcels, array $f, bool $withState = true): Builder
    {
        $zone = app(Clock::class)->zone();
        $like = isset($f['q']) ? Like::has(mb_strtolower(trim($f['q']))) : null;

        return $parcels
            ->when($like, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereRaw("lower(order_number) like ? escape '!'", [$like])->orWhereRaw("lower(awb) like ? escape '!'", [$like])->orWhereRaw("lower(city) like ? escape '!'", [$like])->orWhereRaw("pincode like ? escape '!'", [$like])))
            ->when($withState && isset($f['show']), fn (Builder $q) => $q->whereIn('state', ParcelStates::GROUPS[$f['show']][1] ?? [$f['show']]))
            ->when($f['courier'] ?? null, fn (Builder $q, string $c) => $q->where('courier', $c))
            ->when($f['pay'] ?? null, fn (Builder $q, string $p) => $q->where('cod_minor', $p === 'cod' ? '>' : '=', 0))
            ->when($f['from'] ?? null, fn (Builder $q, string $d) => $q->where('created_at', '>=', Carbon::parse($d, $zone)->startOfDay()->utc()))
            ->when($f['to'] ?? null, fn (Builder $q, string $d) => $q->where('created_at', '<=', Carbon::parse($d, $zone)->endOfDay()->utc()));
    }

    /** How many there are of each group. @return array<string, int> */
    public static function groups(Builder $parcels): array
    {
        $states = $parcels->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');

        return array_map(static fn (array $g): int => (int) $states->only($g[1])->sum(), ParcelStates::GROUPS) + ['all' => (int) $states->sum()];
    }
}
