<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Site\TemplateRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** New template: name, key, kind, style, the template it starts from, description. */
class StoreSiteTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-templates') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $key = is_string($this->input('key')) ? trim($this->input('key')) : '';
        if ($key === '' && is_string($this->input('name'))) {
            $key = Str::slug($this->input('name'));
        }
        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'key' => Str::lower(trim($key, '-')),
            'description' => is_string($this->input('description')) ? trim($this->input('description')) : $this->input('description'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'key' => ['required', 'string', 'min:3', 'max:40', 'regex:/\A[a-z][a-z0-9-]*[a-z0-9]\z/', 'not_in:create', Rule::unique((new \App\Models\SiteTemplate)->getConnectionName().'.site_templates', 'key')],
            'kind' => ['required', Rule::in(['ecommerce', 'dynamic_website'])],
            'style' => ['required', Rule::in(array_keys(TemplateRegistry::STYLES))],
            'based_on' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:200'],
            'template_category_id' => ['nullable', 'integer', Rule::exists((new \App\Models\TemplateCategory)->getConnectionName().'.template_categories', 'id')],
            'color_tags' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Give the template a name.',
            'name.min' => 'Use at least 3 characters for the name.',
            'key.required' => 'Give the template a key.',
            'key.regex' => 'Use lowercase letters, numbers and hyphens, starting with a letter.',
            'key.unique' => 'Another template already uses this key.',
            'key.not_in' => 'This key is reserved. Choose another.',
            'kind.required' => 'Choose whether the template is for online stores or websites.',
            'style.required' => 'Choose a style.',
            'style.in' => 'Choose one of the styles shown.',
            'description.max' => 'Keep the description to 200 characters.',
        ];
    }
}
