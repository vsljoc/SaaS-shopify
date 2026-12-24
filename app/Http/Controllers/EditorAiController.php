<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\EditorAiPlanner;
use App\Support\SiteAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EditorAiController extends Controller
{
    public function __construct(private readonly EditorAiPlanner $planner) {}

    public function plan(Request $request, string $tenantId): JsonResponse
    {
        $site = Tenant::findOrFail($tenantId);
        SiteAccess::authorizeManage($request->user(), $site);
        $data = $request->validate(['message' => ['required', 'string', 'min:3', 'max:500'], 'request_id' => ['required', 'uuid']]);
        $result = $this->planner->plan($request->user(), $site, $data['message'], $data['request_id']);
        return response()->json($result)->header('Cache-Control', 'no-store');
    }
}
