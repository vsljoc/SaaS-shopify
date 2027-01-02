<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InventoryForms;
use App\Models\Inventory\Item;
use App\Models\Inventory\Place;
use App\Services\Billing\PlanLimits;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\Places;
use App\Services\Inventory\StockBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Warehouses, shops and shelves: where the pieces of one stock are. */
final class InventoryPlaceController extends Controller
{
    use InventoryForms;

    private const MOST_AT_ONCE = 100;

    public function __construct(private readonly InventoryAccess $access, private readonly StockBook $book, private readonly Places $places, private readonly ChannelSync $sync, private readonly PlanLimits $limits) {}

    public function index(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $places = $this->places->all($workspace->id);

        return view('inventory.places', $this->shell($r, $workspace) + [
            'places' => $places, 'sums' => $places->mapWithKeys(fn (Place $p): array => [$p->id => $this->places->sums($p)]), 'skus' => $places->count() > 1 ? $this->skus($workspace->id) : collect(),
            'room' => $this->limits->missing($r->user(), $workspace->id, Places::LIMIT),
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $workspace = $this->access->workspace($r);
        $names = $this->places->all($workspace->id)->pluck('name');
        $d = $r->validate([
            // Only asked the first time: what the place is called where everything is now.
            'main' => [Rule::requiredIf($names->isEmpty()), 'nullable', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120', $this->freeName([...$names->all(), ...($names->isEmpty() ? [trim((string) $r->string('main'))] : [])])], 'note' => ['nullable', 'string', 'max:300'],
        ], [], ['main' => 'name of the place your stock is at now']);
        $place = $this->places->add($workspace->id, $d['name'], $d['note'] ?? null, $d['main'] ?? null);

        return redirect()->route('inventory.places.index', ['workspace' => $workspace->id])->with('status', $place->name.' is ready. Move pieces there, or book new stock in there.');
    }

    public function show(Request $r, Place $place): View
    {
        $workspace = $this->mine($r, $place);
        $q = (string) ($r->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');

        return view('inventory.place', $this->shell($r, $workspace) + [
            'place' => $place, 'q' => $q, 'sums' => $this->places->sums($place), 'places' => $this->places->all($workspace->id),
            'items' => $this->places->products($place)->when($q !== '', fn ($items) => $items->search($q))->orderBy('inv_items.name')->orderBy('inv_items.id')->paginate(10)->withQueryString(),
        ]);
    }

    public function update(Request $r, Place $place): RedirectResponse
    {
        $this->mine($r, $place);
        $others = $this->places->all($place->workspace_id)->where('id', '<>', $place->id)->pluck('name')->all();
        $d = $r->validate(['name' => ['required', 'string', 'max:120', $this->freeName($others)], 'note' => ['nullable', 'string', 'max:300']]);
        $this->places->update($place, $d['name'], $d['note'] ?? null);

        return back()->with('status', $place->name.' saved.');
    }

    public function main(Request $r, Place $place): RedirectResponse
    {
        $this->mine($r, $place);
        $this->places->makeMain($place);

        return back()->with('status', $place->name.' is your main place now. No piece was moved.');
    }

    public function destroy(Request $r, Place $place): RedirectResponse
    {
        $workspace = $this->mine($r, $place);
        $this->places->remove($place);

        return redirect()->route('inventory.places.index', ['workspace' => $workspace->id])->with('status', $place->name.' is removed. Its name stays in the history.');
    }

    /** Many products from one place to another, all or none. */
    public function carry(Request $r): RedirectResponse
    {
        $workspace = $this->access->workspace($r);
        $ids = $this->places->all($workspace->id)->pluck('name', 'id');
        $d = $r->validate([
            'from' => ['required', 'integer', Rule::in($ids->keys()->all())], 'to' => ['required', 'integer', 'different:from', Rule::in($ids->keys()->all())],
        ] + $this->lineRules($workspace->id, self::MOST_AT_ONCE, InventoryController::MAX) + ['note' => ['nullable', 'string', 'max:300']], $this->lineMessages() + ['to.different' => 'Choose another place than the one they leave.', 'from.*' => 'Choose a place.', 'to.*' => 'Choose a place.']);
        $lines = $this->lines($workspace->id, $d);
        ksort($lines);
        $rows = array_values(array_filter($d['lines'], static fn (array $row): bool => trim((string) ($row['sku'] ?? '')) !== ''));
        $this->book->db()->transaction(function () use ($r, $d, $lines, $rows): void {
            foreach ($lines as $id => $line) {
                try {
                    $this->book->carry($id, (int) $d['from'], (int) $d['to'], $line['pieces'], ['user_id' => $r->user()->id, 'note' => $d['note'] ?? null]);
                } catch (ValidationException $e) {
                    $sku = mb_strtolower((string) Item::query()->whereKey($id)->value('sku'));
                    $at = array_search($sku, array_map(static fn (array $row): string => mb_strtolower(trim((string) $row['sku'])), $rows), true);
                    throw ValidationException::withMessages(['lines.'.(int) $at.'.pieces' => array_merge(...array_values($e->errors()))]);
                }
            }
        });
        $pieces = array_sum(array_column($lines, 'pieces'));

        return redirect()->route('inventory.places.index', ['workspace' => $workspace->id])->with('status', number_format($pieces).' '.Str::plural('piece', $pieces).' moved from '.$ids[(int) $d['from']].' to '.$ids[(int) $d['to']].'.');
    }

    // -------------------------------------------------------------------------------------------

    /** 404 for places of other people and removed ones. */
    private function mine(Request $r, Place $place): object
    {
        $workspace = $this->access->managed($r->user(), $place->workspace_id);
        abort_if($place->removed_at !== null, 404);

        return $workspace;
    }

    /** @param list<string> $taken */
    private function freeName(array $taken): \Closure
    {
        return static function (string $field, mixed $value, \Closure $fail) use ($taken): void {
            in_array(mb_strtolower(trim((string) $value)), array_map(mb_strtolower(...), $taken), true) ? $fail('You already have a place called "'.trim((string) $value).'".') : null;
        };
    }
}
