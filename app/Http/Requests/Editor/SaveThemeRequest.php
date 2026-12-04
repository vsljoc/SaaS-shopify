<?php

declare(strict_types=1);

namespace App\Http\Requests\Editor;

class SaveThemeRequest extends EditorRequest
{
    public function rules(): array
    {
        return [
            'template_key' => ['sometimes', 'string', 'max:80'],
            'accent_token' => ['sometimes', 'string', 'max:40'],
            'sections' => ['sometimes', 'array'],
            'menus' => ['sometimes', 'array'],
            'seo' => ['sometimes', 'array'],
            'style' => ['sometimes', 'nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'template_key.*' => 'Choose a template for this kind of site.',
            'accent_token.*' => 'Choose one of the accent colours shown.',
            'sections.array' => 'The header, footer and announcement are not in the expected shape.',
            'menus.array' => 'The menus are not in the expected shape.',
            'seo.array' => 'The search settings are not in the expected shape.',
            'style.array' => 'The site style is not in the expected shape.',
        ];
    }
}
