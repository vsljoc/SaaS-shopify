<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ProcessVideoEvent;
use App\Services\Calendar\Video\LiveKit;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** LiveKit's signed events. Checked against the exact raw body, answered at once, applied in the queue. */
final class VideoWebhookController extends Controller
{
    public function __invoke(Request $request, LiveKit $livekit): Response
    {
        abort_unless((bool) config('livekit.webhooks'), 404);
        $event = $livekit->verifyWebhook($request->getContent(), (string) $request->header('Authorization', ''));
        if ($event === null) {
            return response('', 401);
        }
        ProcessVideoEvent::dispatch($event);

        return response('', 200);
    }
}
