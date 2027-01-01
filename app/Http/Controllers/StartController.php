<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\StartSetups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "What do you want to make?": one thing, or a ready-made setup of several that work together. */
final class StartController extends Controller
{
    public function __construct(private readonly StartSetups $setups) {}

    public function index(Request $r): View
    {
        $all = array_filter($this->setups->all(), fn (array $s): bool => count($this->setups->parts($r->user(), $s)) > 1);

        return view('start.index', ['setups' => $all]);
    }

    public function show(Request $r, string $setup): View
    {
        return view('start.setup', ['key' => $setup] + $this->setup($r, $setup));
    }

    public function store(Request $r, string $setup): RedirectResponse
    {
        ['setup' => $of, 'parts' => $possible] = $this->setup($r, $setup);
        $chosen = (array) $r->input('parts', []);
        $data = $r->validate([
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'parts' => ['required', 'array'], 'parts.*' => [Rule::in($possible)],
            'address' => ['nullable', 'string', 'max:255', Rule::requiredIf(($of['meeting'][2] ?? '') === 'in_person' && in_array('booking', $chosen, true))],
            'consent' => [Rule::requiredIf(in_array('chatbot', $chosen, true)), Rule::when(in_array('chatbot', $chosen, true), ['accepted'])],
        ], ['parts.required' => 'Tick at least one thing to make.', 'address.required' => 'Add the address where people come to you.',
            'consent.*' => 'Tick the box that allows visitor questions to be sent to the AI provider, or leave the chatbot out.']);
        $made = $this->setups->make($r->user(), $setup, $data);

        if (in_array('site', $data['parts'], true)) {
            $r->session()->put(StartSetups::SESSION, ['name' => $data['name'], 'page' => $made['page'], 'bot' => $made['bot']]);

            return redirect()->route($of['site'], ['template' => $of['template']])
                ->with('status', ($made['page'] || $made['assistant'] ? 'The rest is ready. ' : '').'Now choose how the site looks; it is connected by itself.');
        }

        return $made['assistant']
            ? redirect()->route('ai.knowledge.index', $made['assistant'])->with('status', 'Made. Now teach the chatbot about your business: it answers once you have published something.')
            : redirect()->route('calendar.pages.index')->with('status', 'Made. Check your hours, then share the address of the booking page.');
    }

    /** @return array{setup: array<string, mixed>, parts: list<string>} */
    private function setup(Request $r, string $key): array
    {
        $setup = $this->setups->all()[$key] ?? null;
        abort_if($setup === null, 404);
        $parts = $this->setups->parts($r->user(), $setup);
        abort_if($parts === [], 404);

        return ['setup' => $setup, 'parts' => $parts];
    }
}
