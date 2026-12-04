<?php

declare(strict_types=1);

namespace App\Http\Requests\Editor;

class UpdateMediaRequest extends EditorRequest
{
    public function rules(): array
    {
        return [
            'alt' => ['present', 'nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'alt.present' => 'Describe the picture for people who cannot see it.',
            'alt.string' => 'Describe the picture in words.',
            'alt.max' => 'Keep the description to 200 characters.',
        ];
    }
}
