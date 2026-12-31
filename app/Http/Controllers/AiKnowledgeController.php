<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ExtractAiKnowledge;
use App\Services\Ai\AiDatabase;
use App\Services\Ai\KnowledgeExtractor;
use App\Services\Ai\KnowledgeService;
use App\Services\Ai\OkfDocument;
use App\Services\Ai\WebPageReader;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Yaml;

class AiKnowledgeController extends Controller
{
    use AiDatabase;

    public function __construct(private KnowledgeService $knowledge, private OkfDocument $okf, private WebPageReader $pages) {}

    public function index(Request $r, string $assistant)
    {
        $a = $this->knowledge->assistant($r->user(), $assistant);
        $sources = $this->db()->table('ai_knowledge_sources as s')->join('ai_knowledge_versions as v', 'v.id', '=', 's.latest_version_id')->where('s.assistant_id', $a->id)->whereNull('s.revoked_at')
            ->select('s.id', 's.title', 's.latest_version_id', 'v.audience', 'v.number', 'v.status', 'v.error', 'v.created_at')->orderByDesc('v.created_at')->paginate(20)->withQueryString();
        $r->validate(['q' => 'nullable|string|max:100']);
        $published = $this->knowledge->published($r->user(), $assistant, $r->boolean('public_only'), (string) $r->input('q', ''));

        // Where the person is: what still has to be checked, and whether visitors already get all of it.
        $now = $this->db()->table('ai_knowledge_sources as s')->join('ai_knowledge_versions as v', 'v.id', '=', 's.latest_version_id')->where('s.assistant_id', $a->id)->whereNull('s.revoked_at')->orderByDesc('v.created_at')->get(['s.id', 's.title', 'v.status', 'v.audience']);

        return response()->view('ai.knowledge', ['assistant' => $a, 'now' => $now, 'waiting' => $now->where('status', '!=', 'approved')->values(),
            'current' => $a->active_release_id !== null && $this->db()->table('ai_knowledge_releases')->where(['id' => $a->active_release_id, 'draft_revision' => $a->knowledge_revision])->exists(),
            'workspace' => $this->db()->table('workspaces')->where('id', $a->workspace_id)->firstOrFail(),
            'sources' => $sources, 'usage' => $this->knowledge->usage($a->workspace_id), 'published' => $published,
            'releases' => $this->db()->table('ai_knowledge_releases')->where('assistant_id', $a->id)->orderByDesc('number')->limit(10)->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $r, string $assistant)
    {
        $this->knowledge->assistant($r->user(), $assistant);
        // A web page brings its own title, so there the field may stay empty.
        $data = $r->validate(['title' => 'nullable|required_without:url|string|max:150', 'audience' => ['required', Rule::in(['editor', 'public'])],
            'file' => 'nullable|file|max:2048', 'content' => 'nullable|string|max:250000', 'url' => 'nullable|string|max:500',
            'faq' => 'nullable|array|max:30', 'faq.*.q' => 'nullable|string|max:500', 'faq.*.a' => 'nullable|string|max:5000'],
            ['title.required_without' => 'Give this source a title.']);
        $faq = $this->faq($data['faq'] ?? []);
        if (count(array_filter([$r->hasFile('file'), $r->filled('content'), $r->filled('url'), $faq !== ''])) !== 1) {
            throw ValidationException::withMessages(['file' => 'Use one way at a time: a file, a web page, questions and answers, or pasted text.']);
        }
        $format = 'txt';
        $filename = null;
        $url = null;
        if ($r->hasFile('file')) {
            [$format, $bytes, $filename] = $this->upload($r);
        } elseif ($r->filled('url')) {
            $page = $this->pages->read($data['url']);
            [$format, $bytes, $url] = ['web', $page['text'], $page['url']];
            $data['title'] = trim((string) ($data['title'] ?? '')) ?: ($page['title'] ?: (string) parse_url($url, PHP_URL_HOST));
        } else {
            $bytes = $faq !== '' ? $faq : $data['content'];
        }
        $id = $this->knowledge->add($r->user(), $assistant, $data, $bytes, $format, $filename, url: $url);
        if ($format === 'pdf') {
            ExtractAiKnowledge::dispatch($id);
        } else {
            $this->knowledge->process($id);
        }
        $source = $this->db()->table('ai_knowledge_versions')->where('id', $id)->value('source_id');

        return redirect()->route('ai.knowledge.source', [$assistant, $source])->with('status', 'Added. Check the text below, then approve it.');
    }

    public function source(Request $r, string $assistant, string $source)
    {
        $a = $this->knowledge->assistant($r->user(), $assistant);
        $s = $this->db()->table('ai_knowledge_sources')->where(['id' => $source, 'assistant_id' => $assistant])->whereNull('revoked_at')->firstOrFail();
        $v = $this->db()->table('ai_knowledge_versions')->where('id', $s->latest_version_id)->firstOrFail();
        $activeVersion = $a->active_release_id ? $this->db()->table('ai_knowledge_release_items as i')->join('ai_knowledge_versions as v', 'v.id', '=', 'i.version_id')->where(['i.release_id' => $a->active_release_id, 'i.source_id' => $source])->select('v.title', 'v.body', 'v.audience', 'v.number')->first() : null;

        return response()->view('ai.knowledge-source', ['assistant' => $a, 'source' => $s, 'version' => $v, 'activeVersion' => $activeVersion,
            'workspace' => $this->db()->table('workspaces')->where('id', $a->workspace_id)->firstOrFail(),
            'pageUrl' => $this->db()->table('ai_knowledge_versions')->where('source_id', $source)->whereNotNull('source_url')->orderByDesc('number')->value('source_url'),
            'okf' => $v->body ? $this->okf->document($v, $source) : null,
            'versions' => $this->db()->table('ai_knowledge_versions')->where('source_id', $source)->select('id', 'number', 'status', 'created_at', 'reviewed_at', 'body', 'title', 'audience')->orderByDesc('number')->paginate(10),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $r, string $assistant, string $source)
    {
        $this->knowledge->assistant($r->user(), $assistant);
        $data = $r->validate(['title' => 'required|string|max:150', 'audience' => ['required', Rule::in(['editor', 'public'])], 'content' => 'nullable|string|max:250000', 'file' => 'nullable|file|max:2048', 'expected_version' => 'required|uuid']);
        if ($r->hasFile('file') === $r->filled('content')) {
            throw ValidationException::withMessages(['file' => 'Upload one replacement file or enter source text.']);
        }
        $s = $this->db()->table('ai_knowledge_sources')->where(['id' => $source, 'assistant_id' => $assistant])->whereNull('revoked_at')->firstOrFail();
        $v = $this->db()->table('ai_knowledge_versions')->where('id', $s->latest_version_id)->firstOrFail();
        $metadata = json_decode($v->metadata ?? '{}', true) ?: [];
        $format = 'md';
        $filename = null;
        if ($r->hasFile('file')) {
            [$format, $bytes, $filename] = $this->upload($r);
        } else {
            $bytes = ($metadata ? "---\n".Yaml::dump($metadata, 24, 2)."---\n" : '').$data['content'];
        }
        $id = $this->knowledge->add($r->user(), $assistant, $data, $bytes, $format, $filename, $source, $data['expected_version']);
        if ($format === 'pdf') {
            ExtractAiKnowledge::dispatch($id);
        } else {
            $this->knowledge->process($id);
        }

        return back()->with('status', 'New draft saved. Check it, then approve and publish it.');
    }

    /** @return array{0: string, 1: string, 2: string} format, content and file name */
    private function upload(Request $r): array
    {
        $file = $r->file('file');
        $format = strtolower($file->getClientOriginalExtension());
        $bytes = file_get_contents($file->getRealPath());
        KnowledgeExtractor::check($format, $bytes);

        return [$format, $bytes, mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 200)];
    }

    /** Filled question and answer rows as text. Half a pair is a mistake worth pointing out. */
    private function faq(array $rows): string
    {
        $out = [];
        foreach ($rows as $i => $row) {
            [$q, $a] = [trim((string) ($row['q'] ?? '')), trim((string) ($row['a'] ?? ''))];
            if ($q === '' && $a === '') {
                continue;
            }
            if ($q === '' || $a === '') {
                throw ValidationException::withMessages(['faq.'.$i.'.a' => 'Question '.($i + 1).' needs both a question and an answer.']);
            }
            $out[] = 'Question: '.$q."\nAnswer: ".$a;
        }

        return implode("\n\n", $out);
    }

    /** Reads a web page source again. A changed page becomes a new draft; what visitors get stays until you publish. */
    public function refetch(Request $r, string $assistant, string $source)
    {
        $this->knowledge->assistant($r->user(), $assistant);
        $s = $this->db()->table('ai_knowledge_sources')->where(['id' => $source, 'assistant_id' => $assistant])->whereNull('revoked_at')->firstOrFail();
        $v = $this->db()->table('ai_knowledge_versions')->where('id', $s->latest_version_id)->firstOrFail();
        $url = $this->db()->table('ai_knowledge_versions')->where('source_id', $source)->whereNotNull('source_url')->orderByDesc('number')->value('source_url');
        abort_unless($url, 404);
        $page = $this->pages->read($url);
        if (trim((string) $v->body) === trim($page['text'])) {
            return back()->with('status', 'The page has not changed since you last added it.');
        }
        $id = $this->knowledge->add($r->user(), $assistant, ['title' => $s->title, 'audience' => $v->audience], $page['text'], 'web', null, $source, $s->latest_version_id, $page['url']);
        $this->knowledge->process($id);

        return back()->with('status', 'The page has changed. Check the new text, approve it, then publish.');
    }

    public function review(Request $r, string $assistant, string $source)
    {
        $this->knowledge->assistant($r->user(), $assistant);
        $r->validate(['version' => 'required|uuid', 'confirm' => 'accepted']);
        $this->db()->table('ai_knowledge_sources')->where(['id' => $source, 'assistant_id' => $assistant, 'latest_version_id' => $r->input('version')])->whereNull('revoked_at')->firstOrFail();
        $this->knowledge->review($r->user(), $assistant, $r->input('version'));

        return back()->with('status', 'Approved. Visitors get it once you publish.');
    }

    public function publish(Request $r, string $assistant)
    {
        $this->knowledge->assistant($r->user(), $assistant);
        $data = $r->validate(['revision' => 'required|integer|min:0', 'confirm' => 'accepted']);
        $this->knowledge->publish($r->user(), $assistant, (int) $data['revision']);

        return back()->with('status', 'Published. Your assistant answers from this now.');
    }

    public function destroy(Request $r, string $assistant, string $source)
    {
        $this->knowledge->assistant($r->user(), $assistant);
        $r->validate(['confirm' => 'accepted']);
        $this->knowledge->delete($r->user(), $assistant, $source);

        return redirect()->route('ai.knowledge.index', $assistant)->with('status', 'Removed everywhere, and erased.');
    }

    public function process(Request $r, string $assistant, string $source)
    {
        $a = $this->knowledge->assistant($r->user(), $assistant);
        $s = $this->db()->table('ai_knowledge_sources')->where(['id' => $source, 'assistant_id' => $a->id])->whereNull('revoked_at')->firstOrFail();
        $this->knowledge->process($s->latest_version_id);

        return back()->with('status', 'Done. This is how it stands now.');
    }

    public function export(Request $r, string $assistant)
    {
        $a = $this->knowledge->assistant($r->user(), $assistant);
        $query = $this->knowledge->publishedQuery($r->user(), $assistant, $r->boolean('public_only'));
        abort_unless((clone $query)->exists(), 422, 'No eligible published knowledge to export.');
        abort_if((clone $query)->sum('v.stored_bytes') > 52428800, 422, 'This release exceeds the 50 MB export limit. Export a smaller set of public sources or reduce the release size.');
        $items = $query->lazyById(25, 'v.id', 'id');
        $path = tempnam(sys_get_temp_dir(), 'okf-');
        try {
            $zip = new \ZipArchive;
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Unable to create export.');
            }
            $index = "---\nokf_version: \"0.3\"\ntitle: ".json_encode($a->name, JSON_UNESCAPED_UNICODE)."\n---\n\n# Knowledge\n\n";
            foreach ($items as $v) {
                $name = 'concepts/'.$v->source_id.'.md';
                $zip->addFromString($name, $this->okf->document($v, $v->source_id));
                $label = str_replace(['[', ']', "\n", "\r"], '', $v->title);
                $index .= '- ['.$label.']('.$name.")\n";
            }
            $zip->addFromString('index.md', $index);
            $zip->close();
            $current = $this->knowledge->assistant($r->user(), $assistant);
            abort_unless((int) $current->knowledge_revision === (int) $a->knowledge_revision && $current->active_release_id === $a->active_release_id, 409, 'Knowledge changed during export. Download the current release again.');

            return response()->download($path, 'knowledge-'.$a->id.'.zip', ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }
    }
}
