<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogue;

/** Catalogue actions without input (delete a collection): authorisation only. */
class ManageCatalogueRequest extends CatalogueRequest
{
    public function rules(): array
    {
        return [];
    }
}
