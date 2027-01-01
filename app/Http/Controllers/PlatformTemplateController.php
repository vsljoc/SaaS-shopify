<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreSiteTemplateRequest;
use App\Http\Requests\UpdateSiteTemplateRequest;
use App\Services\SiteTemplateService;
use App\Services\TemplateCategoryService;
use App\Services\TemplateReleaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Platform console → Templates (design/notes/TEMPLATES.md §4). {template} is the template key.
 * Routes are behind can:manage-templates; the services check it again.
 */
class PlatformTemplateController extends Controller
{
    public function __construct(
        private readonly SiteTemplateService $templates,
        private readonly TemplateReleaseService $releases,
        private readonly TemplateCategoryService $categories,
    ) {}

    public function index(Request $request): View
    {
        return view('platform.templates.index', ['groups' => $this->templates->groups($request->user()), 'categories' => $this->categories->all()]);
    }

    public function create(): View
    {
        return view('platform.templates.create', ['styles' => $this->templates->styles(), 'sources' => $this->templates->sources(), 'categories' => $this->categories->all()]);
    }

    public function store(StoreSiteTemplateRequest $request): RedirectResponse
    {
        $template = $this->templates->create($request->user(), $request->validated());

        return redirect()->route('platform.templates.show', ['template' => $template->key])
            ->with('status', 'Template created. Its draft site is being set up; open it in the editor when it is ready.');
    }

    public function show(Request $request, string $template): View
    {
        $row = $this->templates->find($request->user(), $template);

        return view('platform.templates.show', $this->templates->page($request->user(), $row) + ['categories' => $this->categories->all()]);
    }

    public function update(UpdateSiteTemplateRequest $request, string $template): RedirectResponse
    {
        $row = $this->templates->find($request->user(), $template);
        $this->templates->update($request->user(), $row, $request->details(), $request->file('thumbnail'));

        return redirect()->route('platform.templates.show', ['template' => $row->key])->with('status', 'Template details saved.');
    }

    public function workspace(Request $request, string $template): RedirectResponse
    {
        $row = $this->templates->find($request->user(), $template);
        $this->templates->createWorkspace($request->user(), $row);

        return redirect()->route('platform.templates.show', ['template' => $row->key])
            ->with('status', 'The draft site is being set up from the template\'s current version.');
    }

    public function release(Request $request, string $template): RedirectResponse
    {
        $row = $this->templates->find($request->user(), $template);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']], ['note.max' => 'Keep the note to 200 characters.']);
        $version = $this->releases->release($request->user(), $row, (string) ($data['note'] ?? ''));

        return redirect()->route('platform.templates.show', ['template' => $row->key])->with('status', sprintf(
            'Version %d released. New sites made from %s start from it%s',
            $version, $row->name, $row->status === 'published' ? '.' : ' once you show it in the gallery.',
        ));
    }

    public function visibility(Request $request, string $template): RedirectResponse
    {
        $row = $this->templates->find($request->user(), $template);
        $visible = $request->validate(['visible' => ['required', 'boolean']])['visible'];
        $this->templates->setVisible($request->user(), $row, (bool) $visible);

        return redirect()->route('platform.templates.show', ['template' => $row->key])
            ->with('status', $visible ? $row->name.' is in the template gallery.' : $row->name.' is hidden from the gallery. Sites using it keep working.');
    }

    public function restore(Request $request, string $template, int $version): RedirectResponse
    {
        $row = $this->templates->find($request->user(), $template);
        $released = $this->releases->restore($request->user(), $row, $version);

        return redirect()->route('platform.templates.show', ['template' => $row->key])
            ->with('status', sprintf('Version %d restored as version %d.', $version, $released));
    }
}
