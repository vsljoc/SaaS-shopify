<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Platform\Screens;
use App\Services\AuditLog;
use App\Services\Push\Alerts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Writes one line for every change a signed-in person makes on a screen, in the words the screen itself answered with. */
final class AuditTrail
{
    /** Work in progress, or already listed elsewhere: the editor saves by itself, chats have their own history. */
    private const QUIET = ['sites.editor.pages.update', 'sites.editor.theme', 'sites.editor.ai.*', 'sites.preview*', 'ai.playground.*', 'ai.inbox.*', 'verification.*', 'auth.*', 'logout', 'settings.two-step*', 'settings.push*', 'mcp.token', '*.check', '*.preview', '*.quote'];

    public function __construct(private readonly AuditLog $log) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $response = $next($request);
        $route = $request->route()?->getName();
        if ($request->isMethodSafe() || ! $user instanceof User || $route === null || $response->getStatusCode() >= 400
            || $request->isAttemptingPrecognition() || $request->headers->has('Precognition') || Str::is(self::QUIET, $route)) {
            return $response;
        }
        $said = $request->hasSession() ? (array) $request->session()->get('_flash.new', []) : [];
        if (in_array('errors', $said, true)) {
            return $response;
        }
        $status = in_array('status', $said, true) ? $request->session()->get('status') : null;
        $screen = Screens::current($route);
        $part = Str::headline(Str::afterLast($route, '.'));
        $what = is_string($status) && $status !== '' ? $status : ['Store' => 'Added', 'Update' => 'Changed', 'Destroy' => 'Deleted', 'Publish' => 'Published'][$part] ?? $part;
        $id = $request->route('tenantId');
        $site = is_string($id) ? rescue(fn () => Tenant::query()->find($id), null, false) : null;
        $this->log->add($route, ($screen === null ? '' : Screens::label($screen).': ').$what, $site, $user);
        if ($site !== null) {
            // The others who manage this site; whoever did it knows.
            $path = $screen !== null && str_starts_with((string) Screens::route($screen), 'sites.') ? rescue(fn () => Alerts::path((string) Screens::route($screen), ['tenantId' => $site->getKey()]), null, false) : null;
            Alerts::site($site, 'team', $user->name.' at '.$site->store_name, ($screen === null ? '' : Screens::label($screen).': ').$what, $path ?? Alerts::path('sites.index'), 'team-'.$site->getKey().'-'.$user->id, (int) $user->getKey());
        }

        return $response;
    }
}
