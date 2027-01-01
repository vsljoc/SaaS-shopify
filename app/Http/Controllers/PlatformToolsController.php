<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Platform\ToolCatalog;
use App\Repositories\PlatformSettingsRepository;
use App\Services\ToolSwitches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Platform console → Sidebar & tools: switches every menu item and its options on or off for everybody. */
final class PlatformToolsController extends Controller
{
    public function __construct(private readonly ToolSwitches $tools) {}

    public function edit(PlatformSettingsRepository $settings): View
    {
        return view('platform.tools', ['tools' => $this->tools, 'changed' => $settings->lastChange(ToolSwitches::SETTING)]);
    }

    public function update(Request $request): RedirectResponse
    {
        // What has its switch on another page is not taken here: this page may have been open since before that.
        $known = [Rule::in(array_keys(array_filter(ToolCatalog::all(), static fn (array $tool): bool => ! isset($tool['at']))))];
        $data = $request->validate([
            'shown' => ['required', 'array'], 'shown.*' => ['string', ...$known],
            'on' => ['nullable', 'array'], 'on.*' => ['string', ...$known],
        ], ['*' => 'The switches could not be read. Open the page again and try once more.']);
        $changes = $this->tools->save($data['shown'], $data['on'] ?? [], (int) $request->user()->id);

        $names = static fn (array $keys): string => implode(', ', array_map(static function (string $key): string {
            $tool = ToolCatalog::find($key);

            return isset($tool['parent']) ? ToolCatalog::find($tool['parent'])['label'].': '.$tool['label'] : $tool['label'];
        }, $keys));
        $parts = array_filter([
            $changes['off'] ? 'Switched off: '.$names($changes['off']).'.' : null,
            $changes['on'] ? 'Switched on: '.$names($changes['on']).'.' : null,
        ]);

        return redirect()->route('platform.tools')->with('status', $parts ? 'Saved. '.implode(' ', $parts) : 'Saved. Nothing changed.');
    }
}
