<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Ai\ChatPlayground;
use App\Services\Ai\KnowledgeService;
use Illuminate\Http\Request;

class AiPlaygroundController extends Controller
{
    public function index(Request $request, string $assistant, KnowledgeService $knowledge)
    {
        return response()->view('ai.playground', ['assistant' => $knowledge->assistant($request->user(), $assistant)])->header('Cache-Control', 'private, no-store');
    }

    public function quote(Request $request, string $assistant, ChatPlayground $chat)
    {
        $data = $request->validate(['question' => 'required|string|max:2000', 'audience' => 'required|in:public,editor']);

        return response()->json($chat->quote($request->user(), $assistant, $data['question'], $data['audience']))->header('Cache-Control', 'private, no-store');
    }

    public function answer(Request $request, string $assistant, ChatPlayground $chat)
    {
        $data = $request->validate(['question' => 'required|string|max:2000', 'audience' => 'required|in:public,editor', 'request_id' => 'required|uuid', 'quote' => 'required|string|max:10000', 'consent' => 'accepted']);

        return response()->json($chat->answer($request->user(), $assistant, $data['question'], $data['audience'], $data['request_id'], $data['quote']))->header('Cache-Control', 'private, no-store');
    }
}
