<?php
declare(strict_types=1);
namespace Modules\Tanent\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TenantRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'store_name' => ['required', 'string', 'min:3', 'max:20',Rule::unique('tenants','id')],
            'domain' => ['required', 'string', 'min:3', 'max:255', Rule::unique('domains', 'domain')],
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }


    public function attributes(): array
    {
        return [
            'store_name'=> 'Store Name',
            'domain'=> 'Domain'
        ];
    }
}
