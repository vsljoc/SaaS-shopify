<?php

declare(strict_types=1);

namespace App\Http\Requests\Editor;

/** Editor actions without input (publish, restore, delete): authorisation only. */
class ManageSiteRequest extends EditorRequest
{
    public function rules(): array
    {
        return [];
    }
}
