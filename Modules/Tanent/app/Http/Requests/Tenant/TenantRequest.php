<?php
declare(strict_types=1);
namespace Modules\Tanent\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Tanent\Services\SiteSlug;
use App\Site\TemplateRegistry;

class TenantRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'store_name' => ['required', 'string', 'min:3', 'max:20'],
            'domain' => ['bail', 'required', 'string', 'max:63', function ($attribute, $value) {
                SiteSlug::normalize($value);
            }],
            'template_key' => ['sometimes', 'string', function ($attribute, $value, $fail) {
                $category = $this->routeIs('buildecommerce') ? 'ecommerce' : 'dynamic_website';
                if (! app(TemplateRegistry::class)->selectable($value, $category)) $fail('Choose a template for this site category.');
            }],
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('provision-tenant') ?? false;
    }


    public function attributes(): array
    {
        return [
            'store_name' => $this->routeIs('buildecommerce') ? 'store name' : 'website name',
            'domain' => 'address',
            'template_key' => 'template',
        ];
    }

    /** Plain messages shown beside each field and in the form's error summary. */
    public function messages(): array
    {
        $noun = $this->routeIs('buildecommerce') ? 'store' : 'website';

        return [
            'store_name.required' => "Enter a name for your {$noun}.",
            'store_name.string' => "Enter a name for your {$noun}.",
            'store_name.min' => 'Use at least 3 characters.',
            'store_name.max' => 'Use 20 characters or fewer.',
            'domain.required' => 'Choose an address.',
            'domain.string' => 'Choose an address.',
            'domain.max' => 'Use 63 characters or fewer.',
            'template_key.string' => 'Choose a template for this site category.',
        ];
    }
}
