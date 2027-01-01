<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksMcpRights;
use App\Services\Mcp\McpClient;
use App\Services\Mcp\McpKeys;
use App\Services\Mcp\McpSession;
use App\Services\Mcp\McpSignIn;
use App\Services\Mcp\SignInProblem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * The page on which a signed-in person lets an AI app in (the authorization endpoint of OAuth). The app's request stays
 * in the address and is checked again when the form is sent, so nothing in the form can change who gets access.
 */
final class McpSignInController extends Controller
{
    use ChecksMcpRights;

    public function __construct(private readonly McpSignIn $signIn, private readonly McpKeys $keys) {}

    public function show(Request $r): Response
    {
        try {
            $request = $this->request($r);
        } catch (SignInProblem $problem) {
            return $this->problem($problem);
        }

        return $this->page('mcp.authorize', [
            'client' => $request['client'], 'scopes' => $request['scopes'], 'action' => $r->fullUrl(), 'user' => $r->user(),
            'place' => McpClient::place($request['redirect_uri']), 'onComputer' => ! str_starts_with($request['redirect_uri'], 'https://'),
            'sites' => McpSession::sitesOf($r->user()), 'room' => $this->keys->missing($r->user()),
        ]);
    }

    public function decide(Request $r): Response|RedirectResponse
    {
        try {
            $request = $this->request($r);
        } catch (SignInProblem $problem) {
            return $this->problem($problem);
        }
        $answer = ['state' => $request['state'], 'iss' => McpTokenController::issuer()];
        if ($r->post('decision') !== 'approve') {
            return $this->toApp($request['redirect_uri'], ['error' => 'access_denied'] + $answer);
        }
        try {
            $d = $this->rights($r);
            $code = $this->signIn->approve($r->user(), $request, $d['scopes'], $d['sites'], $d['days']);
        } catch (ValidationException $e) {
            // Back to this same request, whichever page this browser showed last.
            throw $e->redirectTo($r->fullUrl());
        }

        return $this->toApp($request['redirect_uri'], ['code' => $code] + $answer);
    }

    private function request(Request $r): array
    {
        return $this->signIn->request($r->user(), $r->query(), McpTokenController::issuer(), route('api.mcp'));
    }

    /** Only to an address request() found to be the app's own. */
    private function toApp(string $redirect, array $answer): RedirectResponse
    {
        return redirect()->away(McpSignIn::back($redirect, $answer), 303, ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    /** Never sent on by itself: anyone can register an app, and our address must not forward people to theirs. */
    private function problem(SignInProblem $problem): Response
    {
        return $this->page('mcp.authorize-problem', ['problem' => $problem, 'place' => $problem->returnTo === null ? null : McpClient::place($problem->returnTo)], 400);
    }

    private function page(string $view, array $data, int $status = 200): Response
    {
        return response()->view($view, $data, $status)->withHeaders([
            'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer',
            // Not in a frame, or another site could have it clicked unseen.
            'X-Frame-Options' => 'DENY', 'Content-Security-Policy' => "frame-ancestors 'none'",
        ]);
    }
}
