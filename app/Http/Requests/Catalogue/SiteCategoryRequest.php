<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogue;

/** Create or edit a category. Tree rules (depth, cycles, sibling slugs) are checked by the repository. */
class SiteCategoryRequest extends CatalogueRequest
{
    use \App\Http\Requests\Concerns\AsksTheSite;

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $this->askSite($validator, fn (): array => $validator->errors()->hasAny(['name', 'slug', 'parent_id']) ? [] : app(\App\Repositories\SiteCategoryRepository::class)->refusals(
            $this->route('categoryId') === null ? null : (int) $this->route('categoryId'),
            $this->input('parent_id') === null ? null : (int) $this->input('parent_id'), (string) $this->input('name'), (string) $this->input('slug')));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => self::line($this->input('name')),
            'slug' => self::slug($this->input('slug')),
            'tagline' => self::line($this->input('tagline')),
            'description' => self::text($this->input('description')),
            'seo_title' => self::line($this->input('seo_title')),
            'seo_description' => self::line($this->input('seo_description')),
            'parent_id' => $this->input('parent_id') === '' ? null : $this->input('parent_id'),
            'image_media_id' => $this->input('image_media_id') === '' ? null : $this->input('image_media_id'),
            'banner_media_id' => $this->input('banner_media_id') === '' ? null : $this->input('banner_media_id'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:80', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:4000'],
            'image_media_id' => ['nullable', 'integer', 'min:1'],
            'banner_media_id' => ['nullable', 'integer', 'min:1'],
            'image_file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'banner_file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'visible' => ['nullable', 'boolean'],
            'show_in_menu' => ['nullable', 'boolean'],
            'featured' => ['nullable', 'boolean'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:160'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Give the category a name, like Sarees.',
            'name.max' => 'Keep the name to 120 characters.',
            'slug.max' => 'Keep the web address to 80 characters.',
            'slug.regex' => 'Use lowercase letters, numbers and single hyphens, like "silk-sarees".',
            'parent_id.integer' => 'Choose where this category sits from the list.',
            'parent_id.min' => 'Choose where this category sits from the list.',
            'tagline.max' => 'Keep the tagline to 160 characters.',
            'description.max' => 'Keep the description to 4,000 characters.',
            'image_media_id.*' => 'Choose the picture again from your media library.',
            'banner_media_id.*' => 'Choose the banner again from your media library.',
            'image_file.*' => 'Choose a JPG, PNG or WebP picture of 8 MB or less.',
            'banner_file.*' => 'Choose a JPG, PNG or WebP picture of 8 MB or less.',
            'seo_title.max' => 'Keep the search title to 70 characters.',
            'seo_description.max' => 'Keep the search description to 160 characters.',
        ];
    }

    /** The validated fields the repository stores (files are handled by the controller). */
    public function category(): array
    {
        $data = $this->safe()->except(['image_file', 'banner_file']);
        foreach (['tagline', 'description', 'seo_title', 'seo_description', 'slug'] as $key) {
            $data[$key] = (string) ($data[$key] ?? '');
        }
        foreach (['visible', 'show_in_menu', 'featured'] as $key) {
            // Forms send a hidden 0 before each checkbox; a field left out keeps its default.
            $data[$key] = $this->has($key) ? $this->boolean($key) : $key !== 'featured';
        }
        foreach (['parent_id', 'image_media_id', 'banner_media_id'] as $key) {
            $data[$key] = isset($data[$key]) ? (int) $data[$key] : null;
        }

        return $data;
    }
}
