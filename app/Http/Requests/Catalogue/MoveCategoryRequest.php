<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogue;

/** Move a category one place up or down among its siblings. */
class MoveCategoryRequest extends CatalogueRequest
{
    public function rules(): array
    {
        return ['direction' => ['required', 'in:up,down']];
    }

    public function messages(): array
    {
        return ['direction.*' => 'Choose to move the category up or down.'];
    }
}
