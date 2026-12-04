<?php

declare(strict_types=1);

namespace App\Http\Requests\Editor;

use App\Models\Tenant\SitePage;
use App\Support\TenantScope;

class SavePageRequest extends EditorRequest
{
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            // The home page always lives at "/": its slug may be left out, empty or null and is
            // ignored. For other pages an empty slug means "keep the current address".
            'slug' => $this->isHomePage() ? ['sometimes', 'nullable'] : ['sometimes', 'nullable', 'string', 'max:80', $this->slugRule()],
            'visible' => ['sometimes', 'boolean'],
            'seo_title' => ['sometimes', 'nullable', 'string', 'max:70'],
            'seo_description' => ['sometimes', 'nullable', 'string', 'max:160'],
            'sections' => ['sometimes', 'present', 'array', 'max:60'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Give the page a title.',
            'title.max' => 'Keep the title to 120 characters.',
            'slug.string' => 'Choose an address for this page.',
            'slug.max' => 'Keep the address to 80 characters.',
            'visible.boolean' => 'Choose whether the page is shown.',
            'seo_title.max' => 'Keep the search title to 70 characters.',
            'seo_description.max' => 'Keep the search description to 160 characters.',
            'sections.array' => 'The page content is not in the expected shape.',
            'sections.max' => 'A page can hold up to 60 sections.',
        ];
    }

    /** Runs after authorisation (rules are built when the validator is). */
    private function isHomePage(): bool
    {
        $site = $this->site();
        $pageId = (int) $this->route('pageId');

        return $site !== null && $pageId > 0
            && TenantScope::run($site, fn (): bool => SitePage::query()->whereKey($pageId)->where('kind', SitePage::KIND_HOME)->exists());
    }
}
