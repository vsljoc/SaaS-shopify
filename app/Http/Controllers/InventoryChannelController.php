<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Platform\MarketplaceCatalog;
use App\Services\Billing\PlanLimits;
use App\Services\Inventory\Channels;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\MarketplaceApps;
use App\Services\Inventory\Places;
use App\Services\Inventory\SheetDownload;
use App\Services\Inventory\StockFiles;
use App\Services\ToolSwitches;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The stores and marketplaces that sell from the shared stock. */
final class InventoryChannelController extends Controller
{
    public function __construct(private readonly InventoryAccess $access, private readonly Channels $channels, private readonly ChannelSync $sync, private readonly MarketplaceApps $apps, private readonly PlanLimits $limits) {}

    public function index(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $live = fn ($q) => $q->live();
        $markets = array_filter(MarketplaceCatalog::all(), fn (string $kind): bool => $this->sync->allowed($kind, $r->user()), ARRAY_FILTER_USE_KEY);
        $direct = array_filter($markets, fn (array $market, string $kind): bool => $this->direct($r, $kind, $market), ARRAY_FILTER_USE_BOTH);

        return view('inventory.channels', $this->shell($r, $workspace) + [
            'channels' => Channel::query()->connected()->where('workspace_id', $workspace->id)->with('person:id,role')->withCount([
                'listings' => $live, 'listings as linked_count' => fn ($q) => $q->live()->whereNotNull('item_id'), 'listings as error_count' => fn ($q) => $q->live()->whereNotNull('error'),
            ])->orderByRaw("case when kind = 'site' then 0 else 1 end")->orderBy('name')->get(),
            'stores' => $this->channels->freeStores($r->user()),
            'direct' => $direct, 'byFile' => array_diff_key($markets, $direct),
            'sync' => $this->sync, 'room' => $this->limits->missing($r->user(), $workspace->id, Channels::LIMIT),
        ]);
    }

    public function connectStore(Request $r): RedirectResponse
    {
        $workspace = $this->access->workspace($r);
        $channel = $this->channels->connectStore($r->user(), $workspace, (string) $r->validate(['site' => ['required', 'uuid']], ['site.*' => 'Choose a store.'])['site']);

        return redirect()->route('inventory.channels.show', $channel->id)->with('status', $channel->isActive()
            ? $channel->name.' is connected and in step with your stock.' : $channel->name.' is connected. Some numbers differ: compare them below, then start.');
    }

    public function create(Request $r, string $kind): View
    {
        $market = $this->market($r, $kind);
        $workspace = $this->access->workspace($r);
        $direct = $this->direct($r, $kind, $market);
        // With our own app nobody needs keys. While it is not open to everybody, the platform owner can look at both ways.
        $app = ($market['app'] ?? false) && $this->apps->openTo($kind, $r->user()) && ($this->apps->isOpen($kind) || $r->query('by') !== 'keys');

        return view('inventory.connect', $this->shell($r, $workspace) + [
            'listing' => $app ? $this->apps->shown($kind)['listing'] ?? '' : '', 'keysToo' => $app && ! $this->apps->isOpen($kind),
            'kind' => $kind, 'market' => $market, 'closed' => ! $this->sync->allowed($kind), 'way' => $app ? 'app' : ($direct && $r->query('by') !== 'file' ? $market['by'] : 'file'), 'choice' => $direct && $market['by'] === 'signin',
            'files' => Channel::query()->connected()->where(['workspace_id' => $workspace->id, 'kind' => $kind])->get()->filter->isByFile()->values(),
            'room' => $this->limits->missing($r->user(), $workspace->id, Channels::LIMIT),
        ]);
    }

    public function store(Request $r, string $kind): RedirectResponse
    {
        $market = $this->market($r, $kind);
        $workspace = $this->access->workspace($r);
        if ($market['by'] !== 'api') {
            $r->validate(['name' => ['nullable', 'string', 'max:120']]);
        }
        if (($market['app'] ?? false) && $this->apps->isOpen($kind) && $this->apps->ready($kind)) {
            return redirect()->route('inventory.channels.create', ['kind' => $kind, 'workspace' => $workspace->id])->withErrors(['sign_in' => $market['label'].' is connected through its app now. You need no keys.']);
        }
        $channel = $this->channels->connectMarketplace($r->user(), $workspace, $kind, $r->except(['workspace', '_token']));

        return redirect()->route('inventory.channels.show', $channel->id)->with('status', $channel->isByFile()
            ? $channel->name.' is set up.' : $channel->name.' is connected. We are reading your listings now; nothing is sent until you start.');
    }

    public function show(Request $r, Channel $channel, Places $places, ToolSwitches $tools): View
    {
        $workspace = $this->mine($r, $channel);
        $f = $r->validate(['show' => ['nullable', Rule::in(['differ', 'unlinked', 'errors', 'all'])], 'q' => ['nullable', 'string', 'max:100']]) + ['q' => ''];
        $live = fn () => $channel->listings()->live();
        $counts = [
            'differ' => $this->channels->differences($channel)->count(), 'unlinked' => $live()->whereNull('item_id')->where('fulfilled_by_channel', false)->count(),
            'errors' => $live()->whereNotNull('error')->count(), 'all' => $live()->count(),
        ];
        $show = $f['show'] ?? ($channel->status === Channel::REVIEW && $counts['differ'] ? 'differ' : ($counts['unlinked'] ? 'unlinked' : 'all'));
        $listings = match ($show) {
            'differ' => $this->channels->differences($channel), 'unlinked' => $live()->whereNull('item_id')->where('fulfilled_by_channel', false),
            'errors' => $live()->whereNotNull('error'), default => $live(),
        };
        foreach (array_slice(preg_split('/\s+/u', mb_strtolower($f['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6) as $word) {
            $like = Like::has($word);
            $listings->whereRaw("(lower(inv_listings.title) like ? escape '!' or lower(inv_listings.sku) like ? escape '!')", [$like, $like]);
        }

        return view('inventory.channel', $this->shell($r, $workspace) + [
            'channel' => $channel, 'market' => $market = MarketplaceCatalog::find($channel->kind), 'twins' => $this->twins($channel), 'direct' => $market !== null && $this->direct($r, $channel->kind, $market), 'toApp' => ($market['app'] ?? false) && ! $channel->isSignedIn() && $this->apps->isOpen($channel->kind) && $this->apps->ready($channel->kind), 'counts' => $counts, 'show' => $show, 'q' => $f['q'] ?? '',
            'places' => $tools->on('inventory.places') ? $places->all($channel->workspace_id) : collect(),
            'listings' => $listings->with('item.parts')->orderBy('inv_listings.title')->orderBy('inv_listings.id')->paginate(10)->withQueryString(),
            'skus' => $counts['unlinked'] ? Item::query()->where('workspace_id', $channel->workspace_id)->whereNull('archived_at')->orderBy('name')->limit(1000)->get(['sku', 'name']) : collect(),
            'reading' => ! $channel->isSite() && ! $channel->isByFile() && in_array($channel->status, [Channel::REVIEW, Channel::ACTIVE], true) && ! $channel->last_error && ($channel->listings_read_at === null || $channel->setting('reading')),
        ]);
    }

    public function keys(Request $r, Channel $channel): RedirectResponse
    {
        $this->mine($r, $channel);
        abort_if($channel->isSite() || $channel->isByFile() || $channel->isSignedIn(), 404);
        $this->channels->updateKeys($channel, $r->except(['_token', '_method']));

        return back()->with('status', 'The new keys work.');
    }

    public function start(Request $r, Channel $channel): RedirectResponse
    {
        $this->mine($r, $channel);
        $side = $r->validate(['side' => ['required', Rule::in([Channels::OURS, Channels::THEIRS])]], ['side.*' => 'Choose whose numbers are right.'])['side'];
        $this->channels->start($channel, $side, $r->user());

        return redirect()->route('inventory.channels.show', $channel->id)->with('status', $channel->name.' now follows your stock.');
    }

    /** eBay keeps a sold-out listing only when the seller wants that. */
    public function keepSoldOut(Request $r, Channel $channel): RedirectResponse
    {
        $this->mine($r, $channel);
        abort_unless($channel->kind === 'ebay' && $channel->isSignedIn(), 404);
        $this->channels->keepSoldOut($channel);

        return back()->with('status', 'Switched on at eBay. Sold-out listings are hidden there and come back with new stock.');
    }

    /** The place its sales are taken from first. */
    public function place(Request $r, Channel $channel, Places $places): RedirectResponse
    {
        $this->mine($r, $channel);
        $place = $places->find($channel->workspace_id, (int) $r->validate(['place' => ['required', 'integer']], ['place.*' => 'Choose a place.'])['place'])
            ?? throw ValidationException::withMessages(['place' => 'This place is gone. Choose another one.']);
        $channel->update(['place_id' => $place->is_main ? null : $place->id]);

        return back()->with('status', 'Sales at '.$channel->name.' come from '.$place->name.' first.');
    }

    public function pause(Request $r, Channel $channel): RedirectResponse
    {
        $this->mine($r, $channel);
        $this->channels->pause($channel);

        return back()->with('status', $channel->name.' is paused. It keeps the stock it shows now, and its sales are not counted.');
    }

    /** Numbers may have drifted apart while it was paused, so it starts with a comparison again. */
    public function resume(Request $r, Channel $channel): RedirectResponse
    {
        $this->mine($r, $channel);
        abort_unless($channel->status === Channel::PAUSED, 422);
        $channel->update(['status' => $channel->isByFile() ? Channel::ACTIVE : Channel::REVIEW, 'next_try_at' => null] + ($channel->isByFile() ? ['counting_from' => now()] : []));
        $channel->isByFile() || $this->channels->readAgain($channel);

        return redirect()->route('inventory.channels.show', $channel->id)->with('status', $channel->isByFile() ? $channel->name.' is on again.' : 'Compare the numbers, then start '.$channel->name.' again.');
    }

    public function read(Request $r, Channel $channel): RedirectResponse
    {
        $this->mine($r, $channel);
        abort_if($channel->isByFile(), 404);
        $this->channels->readAgain($channel);

        return back()->with('status', $channel->isSite() ? 'The store was read again.' : 'We are reading the listings again.');
    }

    public function link(Request $r, Channel $channel, Listing $listing): RedirectResponse
    {
        $this->mine($r, $channel);
        abort_unless($listing->channel_id === $channel->id, 404);
        $d = $r->validate(['do' => ['required', Rule::in(['link', 'unlink', 'new'])], 'sku' => ['nullable', 'string', 'max:100']]);
        if ($d['do'] === 'unlink') {
            $this->channels->unlink($listing);

            return back()->with('status', 'Unlinked. '.$channel->name.' keeps its own number for "'.$listing->title.'".');
        }
        if ($d['do'] === 'new') {
            $this->channels->addAsProducts($channel, $r->user(), $listing->id);

            return back()->with('status', '"'.$listing->title.'" is in your stock now.');
        }
        $item = app(\App\Services\Inventory\StockBook::class)->bySku($channel->workspace_id, (string) ($d['sku'] ?? ''));
        if (! $item || $item->archived_at !== null) {
            throw ValidationException::withMessages(['sku' => 'None of your products has the SKU "'.($d['sku'] ?? '').'".']);
        }
        $this->channels->link($listing, $item);

        return back()->with('status', '"'.($listing->title ?: $listing->sku).'" now follows '.$item->name.'.');
    }

    public function addAll(Request $r, Channel $channel): RedirectResponse
    {
        $this->mine($r, $channel);
        $count = $this->channels->addAsProducts($channel, $r->user());

        return back()->with('status', $count.' '.Str::plural('product', $count).' added to your stock.');
    }

    // ---- Files --------------------------------------------------------------------------------

    public function stockFile(Request $r, Channel $channel, StockFiles $files): StreamedResponse
    {
        $this->mine($r, $channel);

        return SheetDownload::table($r, 'stock-'.$channel->name, ['SKU', 'Product', 'Stock'], fn (): iterable => $files->stockRows($channel));
    }

    public function stockSheet(Request $r, Channel $channel, StockFiles $files): StreamedResponse
    {
        $this->mine($r, $channel);
        abort_unless($channel->isByFile(), 404);
        $d = $r->validate($this->fileRules() + ['sku_column' => ['nullable', 'string', 'max:100'], 'stock_column' => ['nullable', 'string', 'max:100']], $this->fileMessages());
        $done = $files->fill($channel, $r->file('file')->getRealPath(), $d['sku_column'] ?? null, $d['stock_column'] ?? null);
        if ($done['filled'] === 0) {
            throw ValidationException::withMessages(['file' => 'None of the SKUs in this sheet is in your stock. The first ones are: '.implode(', ', array_slice($done['unknown'], 0, 5)).'.']);
        }
        // The answer is a file, so the message waits for the next page.
        $r->session()->flash('status', 'Your sheet is ready: '.$done['filled'].' '.Str::plural('row', $done['filled']).' filled in.'.$this->unknown($done['unknown']));

        return SheetDownload::answer('stock-sheet-'.$channel->name, $done['type'], static function () use ($done): void {
            echo $done['file'];
        });
    }

    public function orderFile(Request $r, Channel $channel, StockFiles $files): RedirectResponse
    {
        $this->mine($r, $channel);
        abort_unless($channel->isByFile() && $channel->isActive(), 404);
        $r->validate($this->fileRules(), $this->fileMessages());
        $done = $files->orders($channel, $r->file('file')->getRealPath());
        $say = [$done['new'].' new '.Str::plural('order', $done['new']).', '.$done['known'].' already known.'];
        $done['early'] ? $say[] = $done['early'].' from before you connected: kept, but not taken off your stock.' : null;
        $done['skipped'] ? $say[] = $done['skipped'].' '.Str::plural('row', $done['skipped']).' without an order number, SKU or quantity skipped.' : null;

        return back()->with('status', implode(' ', $say).$this->unknown($done['unknown']));
    }

    public function destroy(Request $r, Channel $channel): RedirectResponse
    {
        $workspace = $this->access->managed($r->user(), $channel->workspace_id);
        abort_if($channel->removed_at !== null, 404);
        $this->channels->disconnect($channel);

        return redirect()->route('inventory.channels.index', ['workspace' => $workspace->id])->with('status', $channel->name.' is disconnected and its keys are deleted. It keeps the stock it shows now.');
    }

    // -------------------------------------------------------------------------------------------

    /** 404 for other people's channels, disconnected ones, and marketplaces the platform owner switched off. */
    private function mine(Request $r, Channel $channel): object
    {
        $workspace = $this->access->managed($r->user(), $channel->workspace_id);
        abort_if($channel->removed_at !== null || ! $this->sync->allowed($channel->kind, $r->user()), 404);

        return $workspace;
    }

    /** With keys always; where the seller signs in only once our own app there is set up. */
    private function direct(Request $r, string $kind, array $market): bool
    {
        return $market['by'] === 'api' || ($market['by'] === 'signin' && $this->apps->openTo($kind, $r->user()));
    }

    /** The same marketplace connected the other way: by file next to directly. Both together may mean one account twice. */
    private function twins(Channel $channel): \Illuminate\Support\Collection
    {
        return ! in_array($channel->kind, MarketplaceCatalog::bySignIn(), true) ? collect()
            : Channel::query()->connected()->where(['workspace_id' => $channel->workspace_id, 'kind' => $channel->kind])->whereKeyNot($channel->id)->get()->filter(fn (Channel $c): bool => $c->isByFile() !== $channel->isByFile())->values();
    }

    private function market(Request $r, string $kind): array
    {
        $market = MarketplaceCatalog::find($kind);
        abort_unless($market !== null && $this->sync->allowed($kind, $r->user()), 404);

        return $market;
    }

    private function shell(Request $r, object $workspace): array
    {
        return ['workspace' => $workspace, 'workspaces' => $this->access->choices($r->user(), $workspace)];
    }

    private function fileRules(): array
    {
        return ['file' => ['required', 'file', 'max:8192', 'extensions:csv,txt,tsv,xlsx,xlsm,xls']];
    }

    private function fileMessages(): array
    {
        return ['file.required' => 'Choose a file.', 'file.max' => 'The file may be up to 8 MB.', 'file.extensions' => 'Upload an Excel (.xlsx) or CSV file.', 'file.uploaded' => 'The file could not be uploaded. It may be too large.'];
    }

    private function unknown(array $skus): string
    {
        return $skus === [] ? '' : ' Not in your stock: '.implode(', ', array_slice($skus, 0, 8)).(count($skus) > 8 ? ' and '.(count($skus) - 8).' more' : '').'.';
    }
}
