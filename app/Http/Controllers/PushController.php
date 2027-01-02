<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\SendWebPush;
use App\Services\Ai\ChatTeams;
use App\Services\Push\Alerts;
use App\Services\Push\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Notifications of the person who is signed in: in which browsers, and about what. */
final class PushController extends Controller
{
    public function store(Request $request, WebPush $push): JsonResponse
    {
        $push->subscribe((int) $request->user()->id, $request->only('endpoint', 'keys'), $request->userAgent());

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, WebPush $push): JsonResponse
    {
        $push->unsubscribe((int) $request->user()->id, $request->validate(['endpoint' => 'required|string|max:1000'])['endpoint']);

        return response()->json(['ok' => true]);
    }

    public function update(Request $request, ChatTeams $chats): RedirectResponse
    {
        $on = $request->validate(['on' => ['nullable', 'array'], 'on.*' => ['string', Rule::in([...array_keys(Alerts::KINDS), 'chats'])]])['on'] ?? [];
        $id = (int) $request->user()->id;
        // What is not offered to somebody is not switched off for them.
        Alerts::choose($id, $request->user()->isSuperAdmin() ? $on : [...$on, 'platform']);
        $chats->saveSettings($id, $chats->settings($id)['email'], in_array('chats', $on, true));

        return redirect()->to(route('settings.edit').'#notifications')->with('status', 'Your notifications are saved.');
    }

    public function test(Request $request): JsonResponse
    {
        SendWebPush::dispatch((int) $request->user()->id, ['title' => 'Notifications work', 'body' => 'This is how '.config('platform.name').' tells you when something happens.', 'url' => route('dashboard', [], false), 'tag' => 'test']);

        return response()->json(['ok' => true]);
    }
}
