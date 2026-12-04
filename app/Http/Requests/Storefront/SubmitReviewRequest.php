<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use Illuminate\Foundation\Http\FormRequest;

class SubmitReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('storefront')->check();
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['body' => 'review'];
    }

    public function messages(): array
    {
        return [
            'rating.required' => 'Choose a rating from 1 to 5 stars.',
            'rating.integer' => 'Choose a rating from 1 to 5 stars.',
            'rating.min' => 'Choose a rating from 1 to 5 stars.',
            'rating.max' => 'Choose a rating from 1 to 5 stars.',
            '*.max' => 'The :attribute must be :max characters or fewer.',
        ];
    }
}
