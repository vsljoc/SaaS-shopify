<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\EditorAiSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

final class PlatformEditorAiController extends Controller
{
    public function __construct(private readonly EditorAiSettings $settings) {}

    public function edit(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        return view('platform.editor-ai', ['settings' => $this->settings->overview()]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $validator = Validator::make($request->all(), [
            'enabled' => ['nullable', 'boolean'],
            'consent' => ['nullable', 'boolean'],
            'model' => ['required', 'string', 'max:100', 'regex:/\A[a-zA-Z0-9._-]+\z/'],
            'api_key' => ['nullable', 'string', 'min:20', 'max:500'],
            'remove_key' => ['nullable', 'boolean'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only(['model', 'enabled']));
        }
        $data = $validator->validated();
        if ($request->boolean('enabled') && ! $request->boolean('remove_key')) {
            if (! $request->boolean('consent')) {
                return back()->withErrors(['consent' => 'Confirm that submitted editor requests may be sent to OpenAI.'])
                    ->withInput($request->only(['model', 'enabled']));
            }
            if (empty($data['api_key']) && ! $this->settings->overview()['has_key']) {
                return back()->withErrors(['api_key' => 'Add an OpenAI API key before enabling Editor AI.'])
                    ->withInput($request->only(['model', 'enabled']));
            }
        }
        $this->settings->save($request->boolean('enabled'), $request->boolean('consent'), $data['model'], $data['api_key'] ?? null,
            $request->boolean('remove_key'), (int) $request->user()->id);
        return back()->with('status', 'Editor AI settings saved.');
    }
}
