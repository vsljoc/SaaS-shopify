<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\PlatformSettingsRepository;
use App\Services\Ai\AiBooks;
use App\Services\Ai\AiDatabase;
use App\Services\Ai\KnowledgeMeaning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Checking AI use against the provider's bill, and the search by meaning. */
final class PlatformAiBooksController extends Controller
{
    use AiDatabase;

    public function show(Request $request, AiBooks $books, KnowledgeMeaning $meaning, PlatformSettingsRepository $settings): View
    {
        $month = $request->query('month');
        $month = is_string($month) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) ? $month : now('UTC')->format('Y-m');

        return view('platform.ai-books', ['month' => $month, 'lines' => $books->month($month), 'wrong' => $books->wrong(), 'wrongAnswers' => $books->wrongAnswers(), 'charged' => $books->charged($month),
            'chosen' => $settings->read(KnowledgeMeaning::SETTING), 'progress' => $meaning->progress(),
            'keys' => $this->db()->table('ai_credentials')->where(['provider' => 'openai', 'enabled' => true, 'consent' => true, 'knowledge_consent' => true])->pluck('label', 'id')]);
    }

    public function bill(Request $request, AiBooks $books): RedirectResponse
    {
        $count = ['required', 'integer', 'min:0', 'max:999999999999'];
        $data = $request->validate(['month' => ['required', 'regex:/^20\d\d-(0[1-9]|1[0-2])$/'], 'provider' => ['required', 'in:openai,anthropic'], 'model' => ['required', 'string', 'max:100', 'regex:/\A[a-zA-Z0-9._:-]+\z/'], 'input_tokens' => $count, 'output_tokens' => $count],
            ['input_tokens.*' => 'Copy the number of input tokens, digits only.', 'output_tokens.*' => 'Copy the number of output tokens, digits only.']);
        $books->write($request->user(), $data['month'], $data['provider'], $data['model'], (int) $data['input_tokens'], (int) $data['output_tokens']);

        return redirect()->route('platform.ai.books', ['month' => $data['month']])->with('status', 'The numbers of '.$data['model'].' are saved.');
    }

    public function meaning(Request $request, PlatformSettingsRepository $settings): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean'], 'model' => ['required_if:on,1', Rule::in(KnowledgeMeaning::MODELS)], 'credential_id' => ['required_if:on,1', 'nullable', 'integer',
            Rule::exists($this->db()->getName().'.ai_credentials', 'id')->where(fn (\Illuminate\Database\Query\Builder $q) => $q->where(['provider' => 'openai', 'enabled' => true, 'consent' => true, 'knowledge_consent' => true]))]], ['credential_id.*' => 'Choose a key of OpenAI that is on and may see knowledge.']);
        $settings->write(KnowledgeMeaning::SETTING, ['on' => (bool) $data['on'], 'model' => $data['model'] ?? KnowledgeMeaning::MODELS[0], 'credential_id' => (int) ($data['credential_id'] ?? 0)], (int) $request->user()->id);

        return back()->with('status', $data['on'] ? 'Search by meaning is on. Published text is being prepared now.' : 'Search by meaning is off. Assistants search by words.');
    }
}
