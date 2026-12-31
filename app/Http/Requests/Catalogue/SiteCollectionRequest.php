<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogue;

/** Create or edit a collection and its ordered products. */
class SiteCollectionRequest extends CatalogueRequest
{
    use \App\Http\Requests\Concerns\AsksTheSite;

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $this->askSite($validator, fn (): array => $validator->errors()->hasAny(['name', 'slug']) ? [] : app(\App\Repositories\SiteCollectionRepository::class)->refusals(
            $this->route('collectionId') === null ? null : (int) $this->route('collectionId'), (string) $this->input('name'), (string) $this->input('slug')));
    }

    public const MAX_PRODUCTS = 200;

    protected function prepareForValidation(): void
    {
        $products = $this->input('products');
        $this->merge([
            'name' => self::line($this->input('name')),
            'slug' => self::slug($this->input('slug')),
            'description' => self::text($this->input('description')),
            'seo_title' => self::line($this->input('seo_title')),
            'seo_description' => self::line($this->input('seo_description')),
            'image_media_id' => $this->input('image_media_id') === '' ? null : $this->input('image_media_id'),
            'products' => is_array($products) ? array_values(array_unique(array_filter($products, static fn ($id) => $id !== null && $id !== ''))) : $products,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:80', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            'description' => ['nullable', 'string', 'max:4000'],
            'image_media_id' => ['nullable', 'integer', 'min:1'],
            'image_file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'status' => ['required', 'in:draft,published'],
            'products' => ['nullable', 'array', 'max:'.self::MAX_PRODUCTS],
            'products.*' => ['integer', 'min:1'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:160'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Give the collection a name, like New arrivals.',
            'name.max' => 'Keep the name to 120 characters.',
            'slug.max' => 'Keep the web address to 80 characters.',
            'slug.regex' => 'Use lowercase letters, numbers and single hyphens, like "wedding-edit".',
            'description.max' => 'Keep the description to 4,000 characters.',
            'image_media_id.*' => 'Choose the picture again from your media library.',
            'image_file.*' => 'Choose a JPG, PNG or WebP picture of 8 MB or less.',
            'status.*' => 'Choose Draft or Published.',
            'products.array' => 'Add products from the search above.',
            'products.max' => 'A collection can hold up to '.self::MAX_PRODUCTS.' products.',
            'products.*' => 'One of the products is no longer in your shop. Remove it and save again.',
            'seo_title.max' => 'Keep the search title to 70 characters.',
            'seo_description.max' => 'Keep the search description to 160 characters.',
        ];
    }

    public function collection(): array
    {
        $data = $this->safe()->except(['image_file']);
        foreach (['description', 'seo_title', 'seo_description', 'slug'] as $key) {
            $data[$key] = (string) ($data[$key] ?? '');
        }
        $data['image_media_id'] = isset($data['image_media_id']) ? (int) $data['image_media_id'] : null;
        $data['products'] = array_map('intval', $data['products'] ?? []);

        return $data;
    }
}
