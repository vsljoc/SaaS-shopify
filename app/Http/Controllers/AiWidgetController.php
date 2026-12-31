<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Ai\ChatPlayground;
use App\Services\Ai\WebChats;
use App\Services\Ai\WidgetDeployments;
use App\Services\Ai\WidgetLook;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AiWidgetController extends Controller
{
    public function frame(Request $r, string $deployment, WidgetDeployments $deployments)
    {
        try {
            $r->validate(['origin' => 'required|string|max:255']);
            $d = $deployments->available($deployment, $r->input('origin'));

            // A booking button only shows while its booking page is live.
            $canBook = app(\App\Services\Ai\ChatBooking::class)->target($d) !== null;
            $people = app(WebChats::class)->hasPeople();
            $quick = array_values(array_filter(WebChats::quickReplies($d), fn ($q) => match ($q['type']) { 'booking' => $canBook, 'person' => $people, default => true }));

            return response()->view('ai.widget', ['deployment' => $d, 'quickReplies' => $quick, 'people' => $people, 'look' => WidgetLook::colours($d), 'fields' => WebChats::fields($d)])
                ->header('Cache-Control', 'no-store')
                ->header('Referrer-Policy', 'no-referrer')
                ->header('X-Content-Type-Options', 'nosniff')
                ->header('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
                ->header('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'none'; base-uri 'none'; form-action 'none'; object-src 'none'; frame-ancestors ".$d->origin);
        } catch (\Throwable $error) {
            $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : ($error instanceof RecordNotFoundException || $error instanceof RecordsNotFoundException ? 404 : 503);
            if ($status >= 500) {
                report($error);
            }

            return response('Chat is currently unavailable. Please contact the website directly.', $status)->header('Cache-Control', 'no-store')->header('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        }
    }

    /**
     * What the chat button looks like, read by the script on the website. A paused chatbot answers 404, and the
     * script then shows no button at all. Only public looks are in it, so any website may read it.
     */
    public function launcher(Request $r, string $deployment, WidgetDeployments $deployments)
    {
        $origin = (string) $r->query('origin', '');
        try {
            abort_if($origin === '' || strlen($origin) > 255, 404);
            // Website pages load often; a change or a pause reaches them within a minute. The chat itself stops at once.
            $look = Cache::remember('widget-look:'.$deployment.':'.sha1($origin), 60, fn () => WidgetLook::launcher($deployments->available($deployment, $origin)));
            $response = response()->json($look)->header('Cache-Control', 'public, max-age=60');
        } catch (\Throwable $error) {
            $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : ($error instanceof RecordNotFoundException || $error instanceof RecordsNotFoundException ? 404 : 503);
            if ($status >= 500 && ! $error instanceof HttpExceptionInterface) {
                report($error);
            }
            $response = response()->json([], $status === 403 ? 404 : $status)->header('Cache-Control', 'no-store');
        }

        return $response->header('Access-Control-Allow-Origin', '*')->header('X-Content-Type-Options', 'nosniff');
    }

    public function session(Request $r, string $deployment, WidgetDeployments $deployments)
    {
        $data = $r->validate(['origin' => 'required|string|max:255', 'consent' => 'accepted']);

        return response()->json($deployments->start($deployment, $data['origin']));
    }

    public function message(Request $r, string $deployment, WidgetDeployments $deployments, ChatPlayground $chat)
    {
        $data = $r->validate(['question' => 'required|string|max:2000', 'request_id' => 'required|uuid']);
        abort_unless(strlen($r->bearerToken() ?? '') <= 5000, 401);
        $visitor = $deployments->visitor($deployment, $r->bearerToken() ?? '');
        $answer = $chat->visitorAnswer($visitor, $data['question'], $data['request_id']);

        // Never expose account balances, prices, actor IDs, models or internal source identifiers.
        return response()->json(['answered' => $answer['answered'], 'answer' => $answer['answer'], 'citations' => array_map(fn ($c) => ['title' => $c['title'], 'quote' => $c['quote']], $answer['citations'])]);
    }

    // ---- Saved chats. The chat's secret travels as a bearer token; only its hash is stored. ----

    public function chatStart(Request $r, string $deployment, WebChats $chats)
    {
        $data = $r->validate(['origin' => 'required|string|max:255', 'consent' => 'accepted', 'page' => 'nullable|string|max:2000']);

        return response()->json($chats->start($deployment, $data['origin'], $data['page'] ?? null, $r->ip()));
    }

    public function chatPoll(Request $r, string $deployment, WebChats $chats)
    {
        $after = (int) ($r->validate(['after' => 'nullable|integer|min:0'])['after'] ?? 0);
        [$d, $chat] = $chats->open($deployment, $r->bearerToken() ?? '');

        return response()->json($chats->state($d, $chat, $after));
    }

    public function chatSend(Request $r, string $deployment, WebChats $chats)
    {
        $data = $r->validate(['text' => 'required|string|max:2000', 'client_id' => 'required|uuid']);
        [$d, $chat] = $chats->open($deployment, $r->bearerToken() ?? '');
        $chats->send($d, $chat, $data['text'], $data['client_id']);

        return response()->json(['ok' => true]);
    }

    public function chatDetails(Request $r, string $deployment, WebChats $chats)
    {
        [$d, $chat] = $chats->open($deployment, $r->bearerToken() ?? '');
        $chats->saveDetails($d, $chat, $r->only('name', 'email', 'phone', ...array_keys(WebChats::fields($d))));

        return response()->json(['ok' => true]);
    }

    public function chatPerson(Request $r, string $deployment, WebChats $chats)
    {
        $team = $r->validate(['team' => 'nullable|uuid'])['team'] ?? null;
        [$d, $chat] = $chats->open($deployment, $r->bearerToken() ?? '');
        $chats->askForPerson($d, $chat, $team);

        return response()->json(['ok' => true]);
    }

    /** A single-use booking link carrying this visitor's name and email. */
    public function chatBooking(Request $r, string $deployment, WebChats $chats, \App\Services\Ai\ChatBooking $booking)
    {
        [$d, $chat] = $chats->open($deployment, $r->bearerToken() ?? '');

        return response()->json(['url' => $booking->link($d, $chat)]);
    }

    public function chatForget(Request $r, string $deployment, WebChats $chats)
    {
        [, $chat] = $chats->open($deployment, $r->bearerToken() ?? '');
        $chats->forget($chat);

        return response()->json(['ok' => true]);
    }
}
