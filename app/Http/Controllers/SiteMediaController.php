<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Editor\ManageSiteRequest;
use App\Http\Requests\Editor\UpdateMediaRequest;
use App\Http\Requests\Editor\UploadMediaRequest;
use App\Models\Tenant;
use App\Services\SiteMediaService;
use App\Support\SiteAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The editor's media library (JSON). */
class SiteMediaController extends Controller
{
    public function __construct(private readonly SiteMediaService $media) {}

    public function index(Request $request, string $tenantId): JsonResponse
    {
        $site = Tenant::query()->find($tenantId);
        SiteAccess::authorizeManage($request->user(), $site);
        $page = is_string($request->query('page')) && ctype_digit($request->query('page')) ? (int) $request->query('page') : 1;

        return response()->json($this->media->list($request->user(), $site, min(max(1, $page), 10_000)));
    }

    public function store(UploadMediaRequest $request, string $tenantId): JsonResponse
    {
        return response()->json($this->media->upload($request->user(), $request->site(), $request->file('file')), 201);
    }

    public function update(UpdateMediaRequest $request, string $tenantId, int $mediaId): JsonResponse
    {
        return response()->json($this->media->updateAlt($request->user(), $request->site(), $mediaId, (string) ($request->validated('alt') ?? '')));
    }

    public function destroy(ManageSiteRequest $request, string $tenantId, int $mediaId): JsonResponse
    {
        $result = $this->media->delete($request->user(), $request->site(), $mediaId);
        if (! $result['deleted']) {
            return response()->json([
                'message' => 'This picture is still used. Remove it from these places first.',
                'used_on' => $result['used_on'],
            ], 409);
        }

        return response()->json(['deleted' => true]);
    }
}
