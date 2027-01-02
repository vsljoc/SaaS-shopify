<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\PriceBook;
use App\Services\Inventory\PriceRule;
use App\Services\Inventory\Prices;
use App\Services\Inventory\SheetDownload;
use App\Services\Inventory\StockFiles;
use App\Support\Like;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One price for each product, and how each store and marketplace makes its own from it. */
final class InventoryPriceController extends Controller
{
    private const MOST = 100000000;

    public function __construct(private readonly InventoryAccess $access, private readonly Prices $prices, private readonly PriceBook $book, private readonly ChannelSync $sync) {}

    public function index(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $f = $r->validate(['q' => ['nullable', 'string', 'max:100'], 'show' => ['nullable', Rule::in(['none', 'check', 'under'])]]) + ['q' => '', 'show' => ''];
        $channels = Channel::query()->connected()->where('workspace_id', $workspace->id)->withCount([
            'listings as check_count' => fn ($q) => $q->live()->whereIn('price_hold', PriceBook::TO_CHECK), 'listings as refused_count' => fn ($q) => $q->live()->whereNotNull('price_error'),
        ])->orderByRaw("case when kind = 'site' then 0 else 1 end")->orderBy('name')->get()->filter(fn (Channel $c): bool => $this->sync->allowed($c->kind, $r->user()))->values();
        $ruled =$channels->whereNotNull('price_rule')->pluck('id')->all();
        $active = Item::query()->where('inv_items.workspace_id', $workspace->id)->whereNull('archived_at');
        $show = [
            'none' => fn (Builder $q) => $q->whereNull('inv_items.price_minor'),
            'check' => fn (Builder $q) => $q->whereHas('listings', fn ($l) => $l->live()->whereIn('channel_id', $ruled)->whereIn('price_hold', PriceBook::TO_CHECK)),
            'under' => fn (Builder $q) => $q->whereRaw('inv_items.price_minor < '.Item::COST_SQL),
        ];

        return view('inventory.prices', $this->shell($r, $workspace) + [
            'channels' => $channels, 'filters' => $f,
            'items' => (clone $active)->when($f['show'], fn ($q) => $show[$f['show']]($q))->when($f['q'], fn ($q) => $q->search($f['q']))
                ->with(['parts', 'listings' => fn ($q) => $q->live()->whereIn('channel_id', $channels->pluck('id'))->orderBy('channel_id')])->orderBy('name')->orderBy('id')->paginate(40)->withQueryString(),
            'counts' => ['all' => (clone $active)->count()] + array_map(static fn ($only) => $only(clone $active)->count(), $show),
        ]);
    }

    /** All prices in one table. */
    public function export(Request $r): StreamedResponse
    {
        $workspace = $this->access->workspace($r);

        return SheetDownload::table($r, 'prices', ['SKU', 'Product', 'Currency', 'Cost', 'Your price', 'Store or marketplace', 'Shows there', 'Its currency', 'Should be', 'State'], function () use ($workspace): iterable {
            $names = Channel::query()->connected()->where('workspace_id', $workspace->id)->get()->keyBy('id');
            foreach (Item::query()->where('workspace_id', $workspace->id)->whereNull('archived_at')->with(['parts', 'listings' => fn ($q) => $q->live()])->orderBy('name')->orderBy('id')->lazy(300) as $item) {
                $own = [$item->sku, $item->name, $item->currency, $this->amount($item->costMinor()), $this->amount($item->price_minor)];
                $listings = $item->listings->filter(static fn (Listing $l): bool => $names->has($l->channel_id));
                foreach ($listings as $l) {
                    yield [...$own, $names[$l->channel_id]->name, $this->amount($l->price_minor), $l->price_currency, $names[$l->channel_id]->price_rule === null ? null : $this->amount($l->price_target_minor), $l->price_error ?? PriceBook::HOLDS[$l->price_hold][0] ?? null];
                }
                if ($listings->isEmpty()) {
                    yield [...$own, null, null, null, null, null];
                }
            }
        });
    }

    /** The price of one product, right in the list. */
    public function item(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        abort_if($item->archived_at !== null, 404);
        $d = $r->validate([
            'price' => ['required', 'numeric', 'min:0.01', 'max:'.self::MOST, static function (string $field, mixed $value, \Closure $fail) use ($r, $item): void {
                if ($r->has('was') && (string) $r->input('was') !== (string) $item->price_minor && self::minor($value) !== $item->price_minor) {
                    $fail('The price of '.$item->name.' was changed to '.($item->price_minor === null ? 'none' : Money::format($item->price_minor, $item->currency)).' meanwhile. Load the page again, then decide.');
                }
            }],
            'was' => ['nullable', 'integer'],
        ], ['price.min' => 'Write a price above 0.'], ['price' => 'price']);
        $this->book->set($item, self::minor($d['price']), $r->user()->id);
        $this->sync->announce();

        return back()->with('status', $item->name.' costs '.Money::format($item->price_minor, $item->currency).' now. Your channels that send prices follow in a moment.');
    }

    // ---- One channel --------------------------------------------------------------------------

    public function show(Request $r, Channel $channel): View
    {
        $workspace = $this->mine($r, $channel);
        $f = $r->validate(['show' => ['nullable', Rule::in(['change', 'check', 'alone', 'none', 'refused', 'all'])], 'q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer']]) + ['q' => ''];
        $q = trim((string) ($f['q'] ?? ''));
        $rule = PriceRule::of($channel);
        $pairs = $this->prices->pairs($channel);
        $with = $this->shell($r, $workspace) + ['rates' => $channel->isByFile() ? $this->allRates($channel) : array_map(static fn (array $p): array => [...$p, ''], $pairs),
            'channel' => $channel, 'rule' => $rule, 'pairs' => $pairs, 'currency' => PriceBook::currency($channel), 'q' => $q, 'note' => Prices::NOTES[$channel->kind] ?? null];
        if ($channel->isByFile()) {
            return view('inventory.channel-prices', $with + ['show' => 'all', 'counts' => ['all' => 0], 'reading' => false, 'missing' => 0,
                'items' => Item::query()->where('workspace_id', $channel->workspace_id)->whereNull('archived_at')->when($q !== '', fn ($x) => $x->search($q))->with('parts')->orderBy('name')->orderBy('id')->paginate(40)->withQueryString(), 'prices' => $this->prices]);
        }
        if (! isset($f['page'])) {
            $channel->isSite() ? rescue(fn () => $this->prices->look($channel)) : $this->book->reckon($channel);
        }
        $live = fn (): Builder => Listing::query()->where('inv_listings.channel_id', $channel->id)->live();
        $lists = [
            'change' => $this->prices->differences($channel), 'check' => $this->prices->held($channel), 'alone' => $live()->where(fn ($x) => $x->whereNotNull('own_price_minor')->orWhereIn('price_hold', ['kept', 'several'])),
            'none' => $live()->where('price_hold', 'no_price'), 'refused' => $live()->whereNotNull('price_error'), 'all' => $live()->whereNotNull('item_id'),
        ];
        $counts = array_map(static fn (Builder $x): int => (clone $x)->count(), $lists);
        $show = $channel->price_rule === null ? 'all' : ($f['show'] ?? ($channel->prices_on_at === null && $counts['change'] ? 'change' : ($counts['check'] ? 'check' : 'all')));
        $listings = $lists[$show];
        foreach (array_slice(preg_split('/\s+/u', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6) as $word) {
            $like = Like::has($word);
            $listings->whereRaw("(lower(inv_listings.title) like ? escape '!' or lower(inv_listings.sku) like ? escape '!')", [$like, $like]);
        }
        $agreeable = $this->prices->held($channel, $this->prices->agreeable());

        return view('inventory.channel-prices', $with + [
            'show' => $show, 'counts' => $counts, 'fresh' => $this->prices->isFresh($channel), 'mark' => $this->prices->mark($this->prices->differences($channel)),
            'agreeable' => (clone $agreeable)->count(), 'agreeMark' => $this->prices->mark($agreeable), 'missing' => $this->prices->missing($channel)->count(),
            'listings' => $listings->with('item.parts')->orderBy('inv_listings.title')->orderBy('inv_listings.id')->paginate(40)->withQueryString(),
            'reading' => ! $channel->isSite() && $channel->status !== Channel::PROBLEM && ! $channel->last_error && ($channel->listings_read_at === null || $channel->setting('reading')),
        ]);
    }

    public function rule(Request $r, Channel $channel): RedirectResponse
    {
        $this->mine($r, $channel);
        $byFile = $channel->isByFile();
        $currency = $byFile ? (string) $r->input('currency', PriceBook::currency($channel)) : PriceBook::currency($channel);
        $pairs = $byFile ? $this->prices->pairs($channel, $currency) : $this->prices->pairs($channel);
        $rules = $names = [];
        foreach ($pairs as [$from, $to]) {
            $rules['rates.'.$from.'_'.$to] = ['required', 'numeric', 'min:0.000001', 'max:1000000'];
            $names['rates.'.$from.'_'.$to] = 'exchange rate';
        }
        $d = $r->validate([
            'percent' => ['nullable', 'numeric', 'min:-90', 'max:1000'], 'fixed' => ['nullable', 'numeric', 'min:-1000000', 'max:1000000'], 'round' => ['required', Rule::in(array_keys(PriceRule::ROUND))], 'below_cost' => ['nullable', 'boolean'],
            'currency' => [$byFile ? 'required' : 'nullable', Rule::in(Prices::CURRENCIES)],
        ] + $rules, ['rates.*.required' => 'Write how much one is worth.', 'percent.min' => 'At most 90% less.', 'percent.max' => 'At most 1,000% more.'], $names + ['fixed' => 'fixed amount', 'round' => 'ending']);
        $rates = [];
        foreach ($pairs as [$from, $to]) {
            $rates[PriceRule::pair($from, $to)] = (float) $d['rates'][$from.'_'.$to];
        }
        if ($byFile && $currency !== $channel->setting('currency')) {
            $channel->settings = ['currency' => $currency] + ($channel->settings ?? []);
            $channel->save();
        }
        $on = $channel->prices_on_at !== null;
        $changed = $this->prices->saveRule($channel, new PriceRule((float) ($d['percent'] ?? 0), self::minor($d['fixed'] ?? 0), $d['round'], $rates, (bool) ($d['below_cost'] ?? false)));

        return redirect()->route('inventory.prices.show', $channel->id)->with('status', match (true) {
            ! $changed => 'Nothing changed: this is the rule '.$channel->name.' has.',
            $byFile => 'Saved. The price list below follows this rule.',
            $on => 'Saved. Sending prices is off until you have compared the new ones and started again.',
            default => 'Saved. Compare the prices below. Nothing is sent before you start.',
        });
    }

    public function read(Request $r, Channel $channel): RedirectResponse
    {
        $this->direct($r, $channel);
        $this->prices->look($channel);

        return back()->with('status', $channel->isSite() ? 'The store was read again.' : 'We are reading the prices at '.$channel->name.' again.');
    }

    public function start(Request $r, Channel $channel): RedirectResponse
    {
        $this->direct($r, $channel);
        $this->prices->start($channel, (string) $r->validate(['seen' => ['required', 'string', 'max:64']])['seen']);

        return redirect()->route('inventory.prices.show', $channel->id)->with('status', $channel->name.' follows your prices from now on.');
    }

    public function stop(Request $r, Channel $channel): RedirectResponse
    {
        $this->direct($r, $channel);
        $this->prices->stop($channel);

        return back()->with('status', $channel->name.' keeps the prices it shows now. Its stock goes on as before.');
    }

    public function again(Request $r, Channel $channel): RedirectResponse
    {
        $this->direct($r, $channel);
        $this->prices->again($channel);

        return back()->with('status', 'We are trying again now.');
    }

    /** Products without a price here take the one the channel shows. */
    public function take(Request $r, Channel $channel): RedirectResponse
    {
        $this->direct($r, $channel);
        [$count, $moved] = $this->prices->take($channel, $r->user()->id);

        return back()->with('status', $count.' '.Str::plural('product', $count).' got a price from '.$channel->name.'. '.($moved === 0 ? 'Nothing changes there.'
            : $moved.' of them '.($moved === 1 ? 'gets' : 'get').' a slightly different price there, because its rule rounds.'));
    }

    /** What is different for one listing, or a yes to its unusual price. */
    public function listing(Request $r, Channel $channel, Listing $listing): RedirectResponse
    {
        $this->direct($r, $channel);
        abort_unless($listing->channel_id === $channel->id && $listing->item_id !== null, 404);
        $currency = PriceBook::currency($channel, $listing);
        $whole = PriceRule::wholeOnly($channel->kind, $currency);
        $mrp = (int) ($listing->meta['mrp'] ?? 0);
        $d = $r->validate([
            'do' => ['required', Rule::in([Prices::FOLLOW, Prices::OWN, Prices::KEEP, 'agree'])], 'seen' => ['nullable', 'integer', 'required_if:do,agree'],
            'price' => ['nullable', 'required_if:do,own', 'numeric', 'min:'.($whole ? 1 : 0.01), 'max:'.($mrp > 0 ? $mrp / 100 : self::MOST), ...($whole ? ['integer'] : [])],
        ], ['price.required_if' => 'Write the price it should have.', 'price.min' => 'Write a price above 0.', 'price.integer' => 'Only whole numbers there, without a decimal point.',
            'price.max' => $mrp > 0 ? 'Its MRP there is '.Money::format($mrp, $currency).'. A price may not be higher.' : 'This is too much.']);
        $name = $listing->title ?: $listing->sku;
        if ($d['do'] === 'agree') {
            $done = $this->prices->agree($channel, $listing, (int) $d['seen']);

            return back()->with('status', $name.': '.Money::format($done->price_target_minor, $currency).' is fine.');
        }
        $done = $this->prices->choose($channel, $listing, $d['do'], isset($d['price']) ? self::minor($d['price']) : null);

        return back()->with('status', match ($d['do']) {
            Prices::KEEP => $name.' is left alone: you set its price at '.$channel->name.' yourself.',
            Prices::OWN => $name.' has its own price at '.$channel->name.': '.Money::format($done->own_price_minor, $currency).'.', default => $name.' follows the rule again.',
        });
    }

    /** Yes to every unusual price, as shown. */
    public function agreeAll(Request $r, Channel $channel): RedirectResponse
    {
        $this->direct($r, $channel);
        $count = $this->prices->agreeAll($channel, (string) $r->validate(['seen' => ['required', 'string', 'max:64']])['seen']);

        return back()->with('status', $count.' '.Str::plural('price', $count).' confirmed.');
    }

    // ---- Marketplaces by file -----------------------------------------------------------------

    public function file(Request $r, Channel $channel, StockFiles $files): StreamedResponse
    {
        $this->mine($r, $channel);
        $currency = PriceBook::currency($channel);

        return SheetDownload::table($r, 'prices-'.$channel->name, ['SKU', 'Product', 'Price', 'Currency'], function () use ($channel, $files, $currency): iterable {
            foreach ($files->priceRows($channel) as [$sku, $name, $minor]) {
                yield [$sku, $name, $minor / 100, $currency];
            }
        });
    }

    public function sheet(Request $r, Channel $channel, StockFiles $files): StreamedResponse
    {
        $this->mine($r, $channel);
        abort_unless($channel->isByFile(), 404);
        $d = $r->validate(['file' => ['required', 'file', 'max:8192', 'extensions:csv,txt,tsv,xlsx,xlsm,xls'], 'sku_column' => ['nullable', 'string', 'max:100'], 'price_column' => ['nullable', 'string', 'max:100']],
            ['file.required' => 'Choose a file.', 'file.max' => 'The file may be up to 8 MB.', 'file.extensions' => 'Upload an Excel (.xlsx) or CSV file.', 'file.uploaded' => 'The file could not be uploaded. It may be too large.']);
        $done = $files->fillPrices($channel, $r->file('file')->getRealPath(), $d['sku_column'] ?? null, $d['price_column'] ?? null);
        if ($done['filled'] === 0) {
            throw ValidationException::withMessages(['file' => 'None of the SKUs in this sheet has a price here. The first ones are: '.implode(', ', array_slice($done['unknown'], 0, 5)).'.']);
        }
        $left = count($done['unknown']);
        // The answer is a file, so the message waits for the next page.
        $r->session()->flash('status', 'Your sheet is ready: '.$done['filled'].' '.Str::plural('price', $done['filled']).' filled in.'.($left ? ' Left as they were: '.implode(', ', array_slice($done['unknown'], 0, 8)).($left > 8 ? ' and '.($left - 8).' more' : '').'.' : ''));

        return SheetDownload::answer('price-sheet-'.$channel->name, $done['type'], static function () use ($done): void {
            echo $done['file'];
        });
    }

    // -------------------------------------------------------------------------------------------

    private function mine(Request $r, Channel $channel): object
    {
        $workspace = $this->access->managed($r->user(), $channel->workspace_id);
        abort_if($channel->removed_at !== null || ! $this->sync->allowed($channel->kind, $r->user()), 404);

        return $workspace;
    }

    /** What is only possible where we send the prices ourselves. */
    private function direct(Request $r, Channel $channel): void
    {
        $this->mine($r, $channel);
        abort_if($channel->isByFile(), 404);
    }

    private function shell(Request $r, object $workspace): array
    {
        return ['workspace' => $workspace, 'workspaces' => $this->access->choices($r->user(), $workspace)];
    }

    /** By file the seller chooses the money there, and each choice asks for its own rate. @return list<array{0: string, 1: string, 2: string}> from, to, when it is asked */
    private function allRates(Channel $channel): array
    {
        $rates = [];
        foreach (Prices::CURRENCIES as $to) {
            foreach ($this->prices->pairs($channel, $to) as [$from]) {
                $rates[] = [$from, $to, 'currency='.$to];
            }
        }

        return $rates;
    }

    private static function minor(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function amount(?int $minor): int|float|null
    {
        return $minor === null ? null : $minor / 100;
    }
}
