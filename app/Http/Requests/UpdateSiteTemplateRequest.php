<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Site\TemplateRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Template details: name, description, style, gallery order, colours and thumbnail. */
class UpdateSiteTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-templates') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'description' => ['nullable', 'string', 'max:200'],
            'template_category_id' => ['nullable', 'integer', Rule::exists((new \App\Models\TemplateCategory)->getConnectionName().'.template_categories', 'id')],
            'color_tags' => ['nullable', 'string', 'max:200'],
            'style' => ['required', Rule::in(array_keys(TemplateRegistry::STYLES))],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'custom_palette' => ['sometimes', 'boolean'],
            'palette' => ['nullable', 'array'],
            'palette.*' => ['nullable', 'string', 'max:7'],
            'thumbnail' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_thumbnail' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Give the template a name.',
            'style.in' => 'Choose one of the styles shown.',
            'sort_order.*' => 'Enter a number from 0 to 999.',
            'thumbnail.image' => 'Upload a JPG, PNG or WebP picture.',
            'thumbnail.mimes' => 'Upload a JPG, PNG or WebP picture.',
            'thumbnail.max' => 'The picture must be 4 MB or smaller.',
        ];
    }

    /** @return array{name: string, description: ?string, style: string, sort_order: int, custom_palette: bool, palette: ?array, remove_thumbnail: bool} */
    public function details(): array
    {
        $data = $this->validated();

        return [
            'name' => trim((string) $data['name']),
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'template_category_id' => $data['template_category_id'] ?? null,
            'color_tags' => trim((string) ($data['color_tags'] ?? '')),
            'style' => (string) $data['style'],
            'sort_order' => (int) $data['sort_order'],
            'custom_palette' => $this->boolean('custom_palette'),
            'palette' => is_array($data['palette'] ?? null) ? $data['palette'] : null,
            'remove_thumbnail' => $this->boolean('remove_thumbnail'),
        ];
    }
}
