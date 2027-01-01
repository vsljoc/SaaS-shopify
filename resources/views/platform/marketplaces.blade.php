{{--
    Platform console: which marketplaces customers can connect, and below it our own apps at the marketplaces where
    sellers sign in (App\Services\Inventory\MarketplaceApps). It doubles as the guide to get each app approved.
    Needs $switches (by what has to be approved first: key => tool), $tools (ToolSwitches) and $switched (last change);
    $list (per marketplace: ready, open, refused, saved, inputs, shops, allowed, copy), $changed (last change) and
    $secure (are our addresses https?). Secrets are never shown.
--}}
@extends('layouts.admin', ['console' => true, 'nav' => 'market-apps'])
@section('title', 'Marketplace access')

@php
    $wrong = $errors->any() ? old('kind') : null;
    $groups = [
        'none' => ['Ready now', 'Nobody has to approve anything. Switch on what you want to offer.'],
        'later' => ['Ready now, easier later', 'They work today in a simpler way. Once your app there is approved, your customers only sign in. The steps are further down.'],
        'first' => ['Only after approval', 'Keep these off for your customers. They need an app of yours that the marketplace has approved, and a sign-in this tool does not have yet. You can try them with an account of your own.'],
    ];
    $guide = [
        'shopify' => [
            ['Make the app', 'Open <a class="link" href="https://partners.shopify.com/" target="_blank" rel="noopener">partners.shopify.com</a>, make a free Partner account and create an app in its Dev Dashboard. To offer it in the App Store Shopify takes a one-time fee of $19.'],
            ['Enter the keys here, then send the settings', 'The client ID and secret are under “Settings” of the app. Enter them below first. Then copy the settings file from below, save it as <strong>shopify.app.toml</strong> in an empty folder, and run <strong>npx @shopify/cli@latest app deploy</strong> there.'],
            ['Allow your server', 'In the Dev Dashboard open the app, then “Settings” and “IP allowlist”. Add the address your server goes out with and set it to “Enforced”. Your hoster knows the address. When it changes, change it there first.'],
            ['Ask for access to orders', 'Under “API access requests” ask for protected customer data, without name, address, phone and email. Say: “Orders lower the stock in all channels of the seller. We keep product, pieces and price, and nothing about the buyer.”'],
            ['Try it on a development store', 'Create one in the Dev Dashboard and install the app there. You come back here and the store is connected.'],
            ['Send it in, then open it', 'Describe the app and send it to Shopify for review. They need an account here to try it with, and Shopify has to be on for your customers at the top of this page. When it is approved, enter its App Store address here and choose “The Shopify App Store”.'],
        ],
        'ebay' => [
            ['Make a developer account', 'Sign up at <a class="link" href="https://developer.ebay.com/signin" target="_blank" rel="noopener">developer.ebay.com</a>. eBay checks it before you can go on.'],
            ['Get the Production keys', 'Under “Application Keys” create a keyset for <strong>Production</strong>. eBay keeps it switched off until it can tell you about closed accounts: open “Marketplace account deletion” there, enter your email, the address and the verification token from below, and save.'],
            ['Add the return address', 'Next to the App ID choose “User Tokens”, then “Get a Token from eBay via Your Application” and add an eBay redirect URL. Enter the return address from below for accepted and for declined, and the address of your privacy policy. eBay makes a RuName of it.'],
            ['Enter the keys here', 'App ID, Cert ID and RuName. We try them before they are saved. Then press “Send Test Notification” at eBay: it has to succeed.'],
            ['Ask for more calls in time', 'A new app may ask eBay only so often a day, for all your customers together. When several sell there, apply for the free “Application Growth Check”.'],
        ],
        'etsy' => [
            ['Make the app', 'With your Etsy account (two-step sign-in on) open <a class="link" href="https://www.etsy.com/developers/register" target="_blank" rel="noopener">etsy.com/developers/register</a> and describe it: “Sellers connect their own shop to keep its stock in step with their other channels.” Etsy approves it by hand.'],
            ['Show the trademark sentence', 'Etsy wants it seen in the app. It is there already, wherever your customers connect Etsy.'],
            ['Add the return address', 'In “Your apps” edit the callback URLs of the app and add the return address from below.'],
            ['Enter the keys here', 'Keystring and shared secret. We try them before they are saved. Leave it on “Only me” and connect your own shop: that much Etsy allows at once.'],
            ['Ask for Commercial Access', 'On the page of your app press “Request Commercial Access”. Only after Etsy has agreed can other sellers connect. Then open it to everybody here.'],
        ],
        'walmart' => [
            ['Apply as a solution provider', 'Fill in <a class="link" href="https://gecrm.my.site.com/channelpartnerprospectform/" target="_blank" rel="noopener">Walmart’s form for partners</a> as a company that manages inventory and orders. Walmart’s answer and the contract take about three to five weeks.'],
            ['Open the Solution Provider Center', 'After the contract Walmart invites you there. Your app is registered in it.'],
            ['Register the app', 'Enter the return address and the sign-in address from below. Ask for these rights: items (view), inventory (full), orders (view).'],
            ['Enter the keys here', 'Client ID and client secret. Walmart has no way to try them alone, so the first sign-in shows whether they are right.'],
            ['Show it to Walmart', 'Walmart looks at the app with you before sellers can use it. After that open it to everybody here.'],
        ],
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Marketplace access</h1>
            <p>Choose what your customers can connect. What is off stays hidden from them, and you can still try it yourself.</p>
        </div>
    </div>

    @if (! $tools->on('inventory'))<div class="alert alert--warn" role="note" style="margin-bottom:24px"><x-icon name="alert" /><span>The Inventory tool is off, so nobody sees any marketplace yet, you included. Switch it on under <a class="link" href="{{ route('platform.tools') }}">Sidebar &amp; tools</a>. Your choices here stay as they are.</span></div>@endif
    @if ($errors->any() && $wrong === null)<div class="alert alert--bad" role="alert" style="margin-bottom:24px"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif

    <form method="POST" action="{{ route('platform.marketplaces.open') }}" data-dirty-guard class="tools-form" data-confirm-off="Your customers can’t connect it any more. Accounts that are connected get no stock, and no orders are read there, until you switch it on again. Nothing is deleted." data-confirm-title="Switch this off for your customers?" data-confirm-ok-label="Switch off">
        @csrf @method('PUT')
        <div class="settings">
            @foreach ($groups as $group => [$title, $about])
                <section class="settings__row" aria-labelledby="open-{{ $group }}">
                    <div class="settings__label">
                        <h2 id="open-{{ $group }}">{{ $title }}</h2>
                        <p>{{ $about }}</p>
                    </div>
                    <div class="settings__panel tools">
                        @foreach ($switches[$group] as $key => $tool)
                            <div class="tool">@include('platform.partials.tool-switch', ['key' => $key, 'tool' => $tool])</div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div class="savebar" style="margin-bottom:0">
            <span class="state" data-save-state>{{ $switched ? 'Last changed '.$switched['at']->diffForHumans().($switched['by'] ? ' by '.$switched['by'] : '').'.' : 'Not changed yet.' }}</span>
            <div class="form-actions" style="margin:0"><button class="btn" type="submit">Save switches</button></div>
        </div>
    </form>

    <div class="page-head" style="margin-top:56px">
        <div>
            <h2 id="apps">Your apps</h2>
            <p>At Shopify, eBay, Etsy and Walmart an app of yours can do the work, and your customers only allow it. You apply for each app once. Until its keys are here, eBay, Etsy and Walmart work by stock file and order file, and Shopify with each customer's own keys.</p>
        </div>
    </div>

    @if (! $secure)<div class="alert alert--warn" role="note" style="margin-bottom:24px"><x-icon name="alert" /><span>The addresses below begin with http, and the marketplaces take only https. Open this page on your live site and copy them there.</span></div>@endif

    <div class="settings">
        @foreach ($list as $kind => $market)
            @php
                $byStore = $kind === 'shopify';
                [$colour, $words] = match (true) {
                    $market['refused'] => ['bad', $byStore ? 'Shopify turns your app away' : 'The marketplace refuses these keys'],
                    ! $market['allowed'] => ['', 'Off for your customers'],
                    ! $market['ready'] => ['', $byStore ? 'With their own keys until yours are here' : 'By file until the keys are here'],
                    $byStore && ! $market['open'] => ['warn', 'Only stores that install it'],
                    $market['open'] => ['ok', 'Open to everybody'],
                    default => ['warn', 'Only you can connect it'],
                };
                $shops = number_format($market['shops']).' connected '.\Illuminate\Support\Str::plural('account', $market['shops']);
            @endphp
            <section class="settings__row" id="{{ $kind }}" aria-labelledby="{{ $kind }}-h">
                <div class="settings__label">
                    <h2 id="{{ $kind }}-h">{{ $market['label'] }}</h2>
                    <p><span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span></p>
                    @if ($market['shops'])<p>{{ $shops }}</p>@endif
                    @if (! $market['allowed'] && $tools->on('inventory'))<p>You can set it up and try it. They see it once you switch it on above.</p>@endif
                </div>
                <div class="settings__panel">
                    @if ($market['refused'])<div class="alert alert--bad" role="alert" style="margin-bottom:16px"><x-icon name="alert" /><span>{{ $market['label'] }} did not accept {{ $byStore ? 'your app today. Is the secret still the same there, is your server on the IP allowlist, and may the app read orders?' : 'the keys of your app today. Was the secret renewed there, or the app switched off?' }} Your customers' accounts wait, and go on by themselves once the keys are right.</span></div>@endif
                    <details @if (! $market['ready']) open @endif>
                        <summary class="market-guide__open">How to get the app approved</summary>
                        <ol class="market-guide">@foreach ($guide[$kind] as [$title, $text])<li><strong>{{ $title }}</strong><p>{!! $text !!}</p></li>@endforeach</ol>
                        @foreach ($market['copy'] as $name => [$value, $hint])
                            @php($id = $kind.'-'.\Illuminate\Support\Str::slug($name))
                            <div class="field"><label class="label" for="{{ $id }}">{{ $name }}</label><div class="cal-feed-link">@if (str_contains($value, "\n"))<textarea class="input" id="{{ $id }}" readonly rows="6" wrap="off" spellcheck="false">{{ $value }}</textarea>@else<input class="input" id="{{ $id }}" readonly value="{{ $value }}">@endif<button type="button" class="btn btn--secondary" data-copy="#{{ $id }}">Copy<span class="sr-only"> {{ $name }}</span></button></div><p class="hint">{{ $hint }}</p></div>
                        @endforeach
                    </details>
                    <div class="form-actions">
                        <a class="btn @if ($market['ready']) btn--secondary @endif" href="#keys-{{ $kind }}">{{ $market['ready'] ? 'Change' : 'Enter the keys' }}<span class="sr-only"> of {{ $market['label'] }}</span></a>
                        @if ($market['ready'])
                            <form method="POST" action="{{ route('platform.marketplaces.destroy', $kind) }}" data-confirm="{{ $market['shops'] ? $shops.($market['shops'] === 1 ? ' gets' : ' get').' no stock any more, and no orders are read there, until you enter the same keys again. New ones work '.($byStore ? 'with their own keys.' : 'by file.') : 'Nobody is connected through it now. Your customers can use '.($byStore ? 'their own keys' : 'files').' again.' }}" data-confirm-title="Delete the keys of {{ $market['label'] }}?" data-confirm-danger data-confirm-ok-label="Delete the keys">@csrf @method('DELETE')<button class="btn btn--ghost">Delete the keys</button></form>
                        @endif
                    </div>
                    <section id="keys-{{ $kind }}" data-job="Keys of your {{ $market['label'] }} app" data-job-note="Stored encrypted. Nobody can read them again" @if ($wrong === $kind) data-job-open @endif>
                        <form class="inv-form" method="POST" action="{{ route('platform.marketplaces.update', $kind) }}" autocomplete="off">@csrf @method('PUT')<input type="hidden" name="kind" value="{{ $kind }}">
                            @if ($wrong === $kind)<div class="alert alert--bad" role="alert" style="margin-bottom:16px"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
                            @foreach ($market['inputs'] as $name => $field)
                                @php($secret = $field['secret'] ?? false)
                                <div class="field">
                                    <label class="label" for="{{ $kind }}-{{ $name }}">{{ $field['label'] }}</label>
                                    <input class="input" id="{{ $kind }}-{{ $name }}" name="{{ $name }}" type="{{ $secret ? 'password' : 'text' }}" @unless ($secret) value="{{ $wrong === $kind ? old($name) : ($market['saved'][$name] ?? '') }}" @endunless maxlength="500" autocomplete="{{ $secret ? 'new-password' : 'off' }}" spellcheck="false" @required(! ($secret && $market['ready']) && ! ($field['optional'] ?? false)) data-miss="Copy it from your app at {{ $market['label'] }}" @if ($wrong === $kind && $errors->has($name)) aria-invalid="true" @endif>
                                    @if ($secret && $market['ready'])<p class="hint">Saved. Leave it empty to keep it.</p>@elseif (isset($field['hint']))<p class="hint">{{ $field['hint'] }}</p>@endif
                                </div>
                            @endforeach
                            @php($open = $wrong === $kind ? (bool) old('open') : $market['open'])
                            @if ($byStore)
                            <fieldset class="inv-choice"><legend class="label" style="margin-bottom:10px">What do your customers see when they connect Shopify?</legend>
                                <label class="check"><input type="radio" name="open" value="0" @checked(! $open)><span>The form for their own keys<span class="hint">Until Shopify has approved your app. Stores that install it connect through it already, and you can try it.</span></span></label>
                                <label class="check"><input type="radio" name="open" value="1" @checked($open)><span>The Shopify App Store<span class="hint">Choose this after the approval. It needs the App Store address above.</span></span></label>
                            </fieldset>
                            @else
                            <fieldset class="inv-choice"><legend class="label" style="margin-bottom:10px">Who may connect {{ $market['label'] }} directly?</legend>
                                <label class="check"><input type="radio" name="open" value="0" @checked(! $open)><span>Only me, to try it<span class="hint">Your customers go on by file.</span></span></label>
                                <label class="check"><input type="radio" name="open" value="1" @checked($open)><span>All my customers<span class="hint">Choose this after {{ $market['label'] }} has approved the app for other sellers.</span></span></label>
                            </fieldset>
                            @endif
                            @if ($market['shops'])<p class="hint inv-foot">With the keys of another app, {{ $shops }} would have to sign in again.</p>@endif
                            <div class="form-actions"><button class="btn">{{ $market['ready'] ? 'Save' : (in_array($kind, ['walmart', 'shopify'], true) ? 'Save the keys' : 'Try and save the keys') }}</button></div>
                        </form>
                    </section>
                </div>
            </section>
        @endforeach
    </div>
    @if ($changed)<p class="hint" style="margin-top:24px">Last changed {{ $changed['at']->diffForHumans() }}{{ $changed['by'] ? ' by '.$changed['by'] : '' }}.</p>@endif
@endsection
