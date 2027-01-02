<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Shipping\CourierAccount;
use App\Models\Tenant;
use App\Platform\CourierCatalog;
use App\Shipping\IndianStates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A courier account: the seller's keys, where parcels are picked up, and the usual box. */
final class SaveCourierRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));

        return $site !== null && ($this->user()?->can('manage', $site) ?? false);
    }

    private function saved(): ?CourierAccount
    {
        $id = $this->route('account');

        return $id === null ? null : CourierAccount::query()->connected()->where('tenant_id', (string) $this->route('tenantId'))->findOrFail($id);
    }

    private function courier(): array
    {
        return CourierCatalog::find($this->saved()?->courier ?? (string) $this->route('courier')) ?? abort(404);
    }

    protected function prepareForValidation(): void
    {
        $trim = static fn ($v) => is_string($v) ? trim($v) : $v;
        $keys = array_map($trim, is_array($this->input('keys')) ? $this->input('keys') : []);
        foreach (['gstin', 'area'] as $upper) {
            isset($keys[$upper]) && is_string($keys[$upper]) && $keys[$upper] = mb_strtoupper($keys[$upper]);
        }
        $pickup = array_map($trim, is_array($this->input('pickup')) ? $this->input('pickup') : []);
        if (is_string($pickup['phone'] ?? null)) {
            $pickup['phone'] = (string) preg_replace('/^(?:\+?91|0)(?=\d{10}$)/', '', (string) preg_replace('/[\s\-]+/', '', $pickup['phone']));
        }
        $this->merge(['keys' => $keys, 'pickup' => $pickup]);
    }

    public function rules(): array
    {
        $courier = $this->courier();
        $saved = $this->saved() !== null;
        $rules = [
            'name' => ['nullable', 'string', 'max:80'], 'mode' => ['nullable', Rule::in(['live', 'test'])], 'service' => ['nullable', Rule::in(array_keys($courier['services'] ?? []))],
            'place' => [$courier['place'] === 'typed' ? 'required' : 'nullable', 'string', 'max:120'], 'keys' => [$courier['fields'] === [] ? 'nullable' : 'required', 'array'],
            'pickup' => ['required', 'array'], 'pickup.name' => ['required', 'string', 'max:60'], 'pickup.phone' => ['required', 'regex:/^[6-9][0-9]{9}$/'], 'pickup.email' => ['nullable', 'email', 'max:120'], 'pickup.address' => ['required', 'string', 'min:10', 'max:190'],
            'pickup.city' => ['required', 'string', 'max:30'], 'pickup.state' => ['required', Rule::in(IndianStates::LIST)], 'pickup.pincode' => ['required', 'regex:/^[1-9][0-9]{5}$/'],
            'box' => ['required', 'array'], 'box.length' => SendParcelRequest::BOX['length'], 'box.width' => SendParcelRequest::BOX['width'], 'box.height' => SendParcelRequest::BOX['height'],
        ];
        foreach ($courier['fields'] as $name => $field) {
            $free = ($field['optional'] ?? false) || ($saved && $field['type'] === 'password');
            $rules['keys.'.$name] = [$free ? 'nullable' : 'required', 'string', ...$field['rules']];
        }

        return $rules;
    }

    public function messages(): array
    {
        $say = ['mode.*' => 'Choose real parcels or test.', 'service.*' => 'Choose one of the services shown.', 'place.*' => 'Enter the pickup location exactly as it is called at the courier.', 'pickup.name.*' => 'Who hands over the parcels? Up to 60 characters.',
            'pickup.phone.*' => 'Enter a 10-digit Indian mobile number.', 'pickup.email.*' => 'Check this email address.', 'pickup.address.*' => 'Enter the street address, from 10 to 190 characters.', 'pickup.city.*' => 'Enter the city, up to 30 characters.', 'pickup.state.*' => 'Choose the state.',
            'pickup.pincode.*' => 'Enter the 6-digit pincode.', 'box.length.*' => 'Enter the length in cm, from 1 to 200.', 'box.width.*' => 'Enter the width in cm, from 1 to 200.', 'box.height.*' => 'Enter the height in cm, from 1 to 200.'];
        foreach ($this->courier()['fields'] as $name => $field) {
            $say['keys.'.$name.'.required'] = 'Enter this, from your courier account.';
            $say['keys.'.$name.'.*'] = 'Copy it exactly as your courier shows it.';
        }

        return $say;
    }
}
