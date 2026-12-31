<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\TemplateCategoryService;
use Illuminate\Foundation\Http\FormRequest;

class StoreTemplateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-templates') ?? false;
    }

    public function rules(): array
    {
        return ['name' => ['bail', 'required', 'string', 'min:2', 'max:60', static function (string $field, mixed $value, \Closure $fail): void {
            if ($refusal = app(TemplateCategoryService::class)->refusal(trim((string) $value))) {
                $fail($refusal);
            }
        }]];
    }

    public function messages(): array
    {
        return ['name.required' => 'Give the category a name.', 'name.min' => 'Use at least 2 characters.', 'name.max' => 'Keep the name to 60 characters.'];
    }
}
