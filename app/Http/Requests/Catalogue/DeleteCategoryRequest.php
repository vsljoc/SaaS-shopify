<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogue;

/** Delete a category; its products can be moved to another category first. */
class DeleteCategoryRequest extends CatalogueRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->input('move_to') === '') {
            $this->merge(['move_to' => null]);
        }
    }

    public function rules(): array
    {
        return ['move_to' => ['nullable', 'integer', 'min:1']];
    }

    public function messages(): array
    {
        return ['move_to.*' => 'Choose a category from the list, or leave the products without this one.'];
    }
}
