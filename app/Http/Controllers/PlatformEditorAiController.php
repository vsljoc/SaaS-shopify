<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\EditorAiSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PlatformEditorAiController extends Controller
{
    public function __construct(private readonly EditorAiSettings $settings) {}

    public function edit(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return redirect()->route('platform.ai.index');
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return redirect()->route('platform.ai.index')->with('status', 'Manage provider keys and models in the new AI control centre.');
    }
}
