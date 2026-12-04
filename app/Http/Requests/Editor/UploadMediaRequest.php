<?php

declare(strict_types=1);

namespace App\Http\Requests\Editor;

class UploadMediaRequest extends EditorRequest
{
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Choose a picture to upload.',
            'file.file' => 'Choose a picture to upload.',
            'file.uploaded' => 'The picture did not upload. Try again with a file of 8 MB or less.',
            'file.image' => 'Choose a JPG, PNG or WebP picture.',
            'file.mimes' => 'Choose a JPG, PNG or WebP picture.',
            'file.mimetypes' => 'Choose a JPG, PNG or WebP picture.',
            'file.max' => 'Choose a picture that is 8 MB or smaller.',
        ];
    }
}
