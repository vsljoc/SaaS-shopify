<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Inventory\Channel;
use App\Platform\MarketplaceCatalog;
use App\Platform\ToolCatalog;
use App\Repositories\PlatformSettingsRepository;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\Connectors\ConnectorFailed;
use App\Services\Inventory\Connectors\Shopify;
use App\Services\Inventory\Connectors\SignInConnector;
use App\Services\Inventory\EbayNotices;
use App\Services\Inventory\MarketplaceApps;
use App\Services\Inventory\ShopifyNotices;
use App\Services\ToolSwitches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Platform console → Marketplace access: which of them customers can connect, and our own apps there (how the owner gets them
 * approved, what to enter there, and their keys). The switches are those of the inventory options in ToolCatalog.
 */
final class PlatformMarketplacesController extends Controller
{
    public function __construct(private readonly MarketplaceApps $apps, private readonly ChannelSync $sync, private readonly ToolSwitches $tools) {}

    public function index(Request $r, EbayNotices $notices, PlatformSettingsRepository $settings): View
    {
        $this->owner($r);
        $list = [];
        foreach (MarketplaceCatalog::withOurApp() as $kind) {
            $list[$kind] = MarketplaceCatalog::find($kind) + [
                'ready' => $this->apps->ready($kind), 'open' => $this->apps->isOpen($kind), 'refused' => $this->apps->wasRefused($kind), 'saved' => $this->apps->shown($kind),
                'inputs' => MarketplaceApps::FIELDS[$kind], 'shops' => $this->shops($kind), 'allowed' => $this->sync->allowed($kind), 'copy' => $this->copy($kind, $notices),
            ];
        }

        return view('platform.marketplaces', [
            'list' => $list, 'changed' => $settings->lastChange(MarketplaceApps::SETTING), 'secure' => str_starts_with(InventorySignInController::address('ebay'), 'https://'),
            'tools' => $this->tools, 'switches' => $this->switches(), 'switched' => $settings->lastChange(ToolSwitches::SETTING),
        ]);
    }

    /** What customers can connect. Accounts that are connected already wait while their marketplace is off, and go on later. */
    public function open(Request $r): RedirectResponse
    {
        $this->owner($r);
        $known = ['string', Rule::in(array_map(static fn (string $kind): string => 'inventory.'.$kind, array_keys(MarketplaceCatalog::all())))];
        $given = $r->validate(['shown' => ['required', 'array'], 'shown.*' => $known, 'on' => ['nullable', 'array'], 'on.*' => $known], ['*' => 'The switches could not be read. Open the page again and try once more.']);
        $changes = $this->tools->save($given['shown'], $given['on'] ?? [], (int) $r->user()->id);
        $names = static fn (array $keys): string => implode(', ', array_map(static fn (string $key): string => ToolCatalog::find($key)['label'], $keys));
        $parts = array_filter([
            $changes['on'] ? 'On for your customers: '.$names($changes['on']).'.' : null,
            $changes['off'] ? 'Off for your customers: '.$names($changes['off']).'.' : null,
        ]);

        return redirect()->route('platform.marketplaces')->with('status', $parts ? 'Saved. '.implode(' ', $parts) : 'Saved. Nothing changed.');
    }

    public function update(Request $r, string $kind): RedirectResponse
    {
        $this->owner($r);
        $fields = MarketplaceApps::FIELDS[$kind] ?? abort(404);
        $r->merge(array_map(static fn ($v) => is_string($v) ? trim($v) : $v, $r->only(array_keys($fields))));
        $saved = $this->apps->keys($kind) ?? [];
        // A secret may stay empty while the app is the same: it is saved already and cannot be shown.
        $same = $saved !== [] && $r->input('client_id') === $saved['client_id'];
        $rules = ['open' => ['nullable', 'boolean']];
        $say = [];
        foreach ($fields as $name => $field) {
            $rules[$name] = [...(($field['optional'] ?? false) ? ['nullable', 'required_if:open,1'] : [$same && ($field['secret'] ?? false) ? 'nullable' : 'required']), 'string', 'regex:'.$field['form']];
            $say[$name.'.required'] = $say[$name.'.required_if'] = $field['missing'] ?? 'Enter the '.$field['label'].'.';
            $say[$name.'.regex'] = $field['wrong'] ?? 'Copy the '.$field['label'].' exactly as it is shown there, without spaces.';
        }
        $given = $r->validate($rules, $say);
        $keys = [];
        foreach ($fields as $name => $field) {
            $keys[$name] = (string) (($given[$name] ?? '') ?: (($field['optional'] ?? false) ? '' : $saved[$name]));
        }
        $connector = $this->sync->connector($kind);
        if ($connector instanceof SignInConnector && $keys !== $saved) {
            try {
                $connector->tryApp($keys);
            } catch (ConnectorFailed $e) {
                throw ValidationException::withMessages(['client_id' => $e->getMessage()]);
            }
        }
        $open = (bool) ($given['open'] ?? false);
        $this->apps->save($kind, $keys, $open, $r->user()->id);
        if ($keys !== $saved) {
            // Accounts that waited for the right keys go on with the next run, not when their waiting time is over.
            Channel::query()->connected()->where('kind', $kind)->whereNotNull('settings->account')->update(['next_try_at' => null]);
        }
        $label = MarketplaceCatalog::find($kind)['label'];
        if ($open && ! $this->sync->allowed($kind)) {
            return redirect()->route('platform.marketplaces')->with('status', $label.' is saved. It is still off for your customers: '.($this->tools->on('inventory') ? 'switch it on at the top of this page.' : 'the whole Inventory tool is off under Sidebar & tools.'));
        }
        if ($kind === 'shopify') {
            return redirect()->route('platform.marketplaces')->with('status', $open ? 'Shopify is saved. Your customers are sent to your app in the Shopify App Store now.' : 'Shopify is saved. A store that installs your app connects through it; your customers still see the form for their own keys.');
        }

        return redirect()->route('platform.marketplaces')->with('status', $open ? $label.' is saved. Every customer can connect it directly now.' : $label.' is saved. Only you can connect it directly, until you open it to everybody.');
    }

    public function destroy(Request $r, string $kind): RedirectResponse
    {
        $this->owner($r);
        abort_unless($this->apps->ready($kind), 404);
        $this->apps->remove($kind, $r->user()->id);

        return redirect()->route('platform.marketplaces')->with('status', 'The keys of '.MarketplaceCatalog::find($kind)['label'].' are deleted. '.($kind === 'shopify' ? 'Your customers connect it with their own keys again.' : 'It works by file again.'));
    }

    private function owner(Request $r): void
    {
        abort_unless($r->user()->isSuperAdmin(), 403);
    }

    /** Every marketplace with its switch, by what has to be approved first. @return array<string, array<string, array<string, mixed>>> */
    private function switches(): array
    {
        $accounts = Channel::query()->connected()->where('kind', '<>', Channel::SITE)->groupBy('kind')->selectRaw('kind, count(*) as accounts')->toBase()->pluck('accounts', 'kind');
        $groups = ['none' => [], 'later' => [], 'first' => []];
        foreach (array_keys(MarketplaceCatalog::all()) as $kind) {
            $tool = ToolCatalog::find('inventory.'.$kind);
            $group = MarketplaceCatalog::approval($kind);
            if ($group === 'later') {
                $tool['about'] = match (true) {
                    $this->apps->ready($kind) && $this->apps->isOpen($kind) => 'Directly, through your app.',
                    $this->apps->ready($kind) => $tool['about'].' Your app is set up below, but only you can use it.',
                    default => $tool['about'].' Directly once your app is approved.',
                };
            }
            if ($n = (int) ($accounts[$kind] ?? 0)) {
                $shops = number_format($n).' '.Str::plural('account', $n);
                $tool['note'] = $shops.($n === 1 ? ' is' : ' are').' connected.';
                $tool['off'] = $shops.($n === 1 ? ' gets' : ' get').' no stock any more once you save';
            }
            $groups[$group]['inventory.'.$kind] = $tool + ['off' => 'Your customers can’t connect it any more once you save'];
        }

        return $groups;
    }

    private function shops(string $kind): int
    {
        return Channel::query()->connected()->where('kind', $kind)->whereNotNull('settings->account')->when($kind === 'shopify', fn ($q) => $q->where('settings->by_app', true))->count();
    }

    /** Shopify takes the privacy addresses of an app from this file (shopify app deploy). */
    private function shopifyFile(): string
    {
        $text = static fn (string $value): string => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $notices = $text(ShopifyNoticeController::address());

        return implode("\n", [
            'name = '.$text((string) config('app.name')),
            'client_id = '.$text($this->apps->shown('shopify')['client_id'] ?? 'the Client ID of your app'),
            'application_url = '.$text(ShopifySignInController::address()),
            'embedded = false',
            '',
            '[access_scopes]',
            'scopes = '.$text(implode(',', Shopify::SCOPES)),
            '',
            '[auth]',
            'redirect_urls = ['.$text(ShopifySignInController::back()).']',
            '',
            '[webhooks]',
            'api_version = '.$text((string) config('inventory.shopify.version')),
            '',
            '[[webhooks.subscriptions]]',
            'topics = ['.$text(ShopifyNotices::REMOVED).']',
            'uri = '.$notices,
            '',
            '[[webhooks.subscriptions]]',
            'compliance_topics = ['.implode(', ', array_map($text, ShopifyNotices::PRIVACY)).']',
            'uri = '.$notices,
        ]);
    }

    /** What the owner copies into the form at the marketplace. @return array<string, array{0: string, 1: string}> name => value and hint */
    private function copy(string $kind, EbayNotices $notices): array
    {
        $back = InventorySignInController::address($kind);

        return match ($kind) {
            'shopify' => [
                'Settings file' => [$this->shopifyFile(), 'Step 2, saved as shopify.app.toml. It tells Shopify the addresses, the rights and the privacy notices in one go.'],
                'App URL' => [ShopifySignInController::address(), 'Only if you enter it by hand. It is in the settings file.'],
                'Redirect URL' => [ShopifySignInController::back(), 'The same.'],
            ],
            'ebay' => [
                'Address for closed accounts' => [EbayAccountDeletionController::address(), 'Step 2, "Marketplace account deletion notification endpoint".'],
                'Verification token' => [$notices->token(), 'Step 2, below that address.'],
                'Return address' => [$back, 'Step 3, for "Your auth accepted URL" and for "Your auth declined URL".'],
            ],
            'etsy' => ['Return address' => [$back, 'Step 3, as callback URL.']],
            default => ['Return address' => [$back, 'Step 3, as redirect URL.'], 'Sign-in address' => [route('inventory.channels.create', $kind), 'Step 3, as App Login URL. Sellers who start in the Walmart App Store come here.']],
        };
    }
}
