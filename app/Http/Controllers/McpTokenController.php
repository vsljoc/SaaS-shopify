<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Mcp\McpClients;
use App\Services\Mcp\McpKeys;
use App\Services\Mcp\McpSignIn;
use App\Services\Mcp\SignInProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What AI apps themselves call to be connected by sign-in. No cookies or session; every answer is JSON. */
final class McpTokenController extends Controller
{
    /** Address of this platform as the one that signs people in: exactly the same in every answer. */
    public static function issuer(): string
    {
        return rtrim(url('/'), '/');
    }

    /** RFC 9728: who signs people in for /mcp. */
    public function resource(): JsonResponse
    {
        return $this->document([
            'resource' => route('api.mcp'), 'authorization_servers' => [self::issuer()], 'scopes_supported' => array_keys(McpKeys::SCOPES),
            'bearer_methods_supported' => ['header'], 'resource_name' => config('platform.name'),
        ]);
    }

    /** RFC 8414: how. */
    public function server(): JsonResponse
    {
        return $this->document([
            'issuer' => self::issuer(), 'authorization_endpoint' => route('mcp.authorize'), 'token_endpoint' => route('api.mcp.token'),
            'registration_endpoint' => route('api.mcp.register'), 'revocation_endpoint' => route('api.mcp.revoke'),
            'response_types_supported' => ['code'], 'response_modes_supported' => ['query'], 'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'], 'token_endpoint_auth_methods_supported' => ['none'], 'revocation_endpoint_auth_methods_supported' => ['none'],
            'client_id_metadata_document_supported' => true, 'authorization_response_iss_parameter_supported' => true, 'scopes_supported' => array_keys(McpKeys::SCOPES),
        ]);
    }

    public function register(Request $r, McpClients $clients): JsonResponse
    {
        try {
            return $this->answer($clients->register($r->json()->all()), 201);
        } catch (SignInProblem $problem) {
            return $this->refused($problem);
        }
    }

    public function token(Request $r, McpSignIn $signIn): JsonResponse
    {
        try {
            // Only what is in the body: an address ends up in logs.
            return $this->answer($signIn->token($r->request->all(), route('api.mcp')));
        } catch (SignInProblem $problem) {
            return $this->refused($problem);
        }
    }

    public function revoke(Request $r, McpSignIn $signIn): JsonResponse
    {
        $token = $r->request->get('token');
        if (is_string($token)) {
            $signIn->forget($token);
        }

        return $this->answer([]);
    }

    private function document(array $data): JsonResponse
    {
        return response()->json($data, 200, ['Cache-Control' => 'public, max-age=300'], JSON_UNESCAPED_SLASHES);
    }

    private function answer(array $data, int $status = 200): JsonResponse
    {
        return response()->json((object) $data, $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'], JSON_UNESCAPED_SLASHES);
    }

    private function refused(SignInProblem $problem): JsonResponse
    {
        return $this->answer(['error' => $problem->error, 'error_description' => $problem->getMessage()], 400);
    }
}
