<?php

declare(strict_types=1);

namespace App\Http\Requests\Editor;

use Illuminate\Validation\Rule;

class CreatePageRequest extends EditorRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:80', $this->slugRule()],
            'from' => ['sometimes', Rule::in(['blank', 'copy'])],
            'copy_of' => ['required_if:from,copy', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Give the page a title.',
            'title.max' => 'Keep the title to 120 characters.',
            'slug.max' => 'Keep the address to 80 characters.',
            'from.in' => 'Start from a blank page or a copy of another page.',
            'copy_of.required_if' => 'Choose the page to copy.',
            'copy_of.integer' => 'Choose the page to copy.',
            'copy_of.min' => 'Choose the page to copy.',
        ];
    }
}
