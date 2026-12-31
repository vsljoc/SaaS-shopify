<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiteProjectRequest extends FormRequest
{
    use Concerns\AsksTheSite;

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $this->askSite($validator, function () use ($validator): array {
            $title = $this->route('projectId') === null && ! $validator->errors()->has('title') ? trim((string) $this->input('title')) : '';

            return $title === '' ? [] : array_filter(['title' => app(\App\Repositories\SiteProjectRepository::class)->titleRefusal($title)]);
        });
    }

    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));
        return $site !== null && $site->site_type === 'dynamic_website'
            && $this->user()?->can('manage', $site) === true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['required', 'string', 'max:360'],
            'body' => ['required', 'string', 'max:10000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Give the project a title.',
            'title.max' => 'Keep the title to 160 characters.',
            'summary.required' => 'Write a short summary for the project card.',
            'summary.max' => 'Keep the summary to 360 characters.',
            'body.required' => 'Write the project story.',
            'body.max' => 'Keep the project story to 10,000 characters.',
            'status.required' => 'Choose Draft or Published.',
            'status.in' => 'Choose Draft or Published.',
            'image.image' => 'Choose a JPG, PNG or WebP picture.',
            'image.mimes' => 'Choose a JPG, PNG or WebP picture.',
            'image.max' => 'Choose a picture that is 5 MB or smaller.',
            'image.uploaded' => 'The picture did not upload. Try again with a file of 5 MB or less.',
        ];
    }

    public function attributes(): array
    {
        return ['body' => 'project story', 'image' => 'picture'];
    }
}
