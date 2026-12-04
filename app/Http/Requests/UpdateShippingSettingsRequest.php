<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Shipping\IndianStates;
use App\Shipping\ShippingSettings;
use App\Support\Rupees;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Store → Shipping (design/notes/PAYMENTS.md §1, §5). Rupee fields accept ₹ and commas. */
class UpdateShippingSettingsRequest extends FormRequest
{
    private const MONEY = ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $rates = is_array($this->input('rates')) ? $this->input('rates') : [];
        foreach (['flat', 'extra_per_500g', 'free_over'] as $key) {
            $rates[$key] = Rupees::normalize($rates[$key] ?? null);
        }
        foreach (['slabs', 'state_extra'] as $list) {
            $rows = [];
            foreach (is_array($rates[$list] ?? null) ? $rates[$list] : [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $row['price'] = Rupees::normalize($row['price'] ?? null);
                // Empty rows (the form always offers one) are ignored.
                $filled = array_filter($row, static fn ($v) => $v !== null && $v !== '');
                if ($filled !== []) {
                    $rows[] = $row;
                }
            }
            $rates[$list] = $rows;
        }
        $this->merge(['rates' => $rates]);
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::in(['own', 'platform'])],
            'origin_state' => ['nullable', Rule::in(IndianStates::LIST)],
            'origin_pincode' => ['nullable', 'regex:/^\d{6}$/'],
            'rates.type' => ['required', Rule::in(['flat', 'weight'])],
            'rates.flat' => self::MONEY,
            'rates.extra_per_500g' => self::MONEY,
            'rates.free_over' => self::MONEY,
            'rates.slabs' => ['array', 'max:20'],
            'rates.slabs.*.up_to_grams' => ['required', 'integer', 'min:1', 'max:100000', 'distinct'],
            'rates.slabs.*.price' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'rates.state_extra' => ['array', 'max:40'],
            'rates.state_extra.*.state' => ['required', Rule::in(IndianStates::LIST), 'distinct'],
            'rates.state_extra.*.price' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'eta' => ['nullable', 'string', 'max:60'],
            'pincodes.mode' => ['required', Rule::in(['all', 'only', 'except'])],
            'pincodes.list' => ['nullable', 'string', 'max:20000'],
        ];
    }

    public function messages(): array
    {
        $money = 'Enter an amount in rupees, like 99 or 1,499.50.';

        return [
            'mode.*' => 'Choose Studio shipping or your own shipping.',
            'origin_state.in' => 'Choose a state from the list.',
            'origin_pincode.regex' => 'Enter a 6-digit pincode.',
            'rates.type.*' => 'Choose a flat rate or rates by weight.',
            'rates.flat.regex' => $money,
            'rates.extra_per_500g.regex' => $money,
            'rates.free_over.regex' => $money,
            'rates.slabs.max' => 'Use up to 20 weight bands.',
            'rates.slabs.*.up_to_grams.required' => 'Enter the weight this band goes up to, in grams.',
            'rates.slabs.*.up_to_grams.*' => 'Enter a weight from 1 to 100,000 grams, different for each band.',
            'rates.slabs.*.price.*' => $money,
            'rates.state_extra.*.state.*' => 'Choose each state once.',
            'rates.state_extra.*.price.*' => $money,
            'eta.max' => 'Keep the delivery estimate to 60 characters.',
            'pincodes.mode.*' => 'Choose where you deliver.',
            'pincodes.list.max' => 'The pincode list is too long.',
        ];
    }

    /** The shipping document in paise (ShippingSettings shape). */
    public function document(): array
    {
        $data = $this->validated();
        $money = static fn (mixed $v): ?int => $v === null || $v === '' ? null : Rupees::toMinor((string) $v);
        $pincodeMode = $data['pincodes']['mode'];
        $list = ShippingSettings::pincodeList((string) ($data['pincodes']['list'] ?? ''));

        return ShippingSettings::normalise([
            'mode' => $data['mode'],
            'origin_state' => $data['origin_state'] ?? null,
            'origin_pincode' => $data['origin_pincode'] ?? null,
            'rates' => [
                'type' => $data['rates']['type'],
                'flat_minor' => $money($data['rates']['flat'] ?? null) ?? 0,
                'slabs' => array_map(static fn (array $s): array => ['up_to_grams' => (int) $s['up_to_grams'], 'minor' => $money($s['price'])], $data['rates']['slabs'] ?? []),
                'extra_per_500g_minor' => $money($data['rates']['extra_per_500g'] ?? null) ?? 0,
                'free_over_minor' => $money($data['rates']['free_over'] ?? null),
                'state_extra' => array_map(static fn (array $s): array => ['state' => $s['state'], 'minor' => $money($s['price'])], $data['rates']['state_extra'] ?? []),
            ],
            'eta' => $data['eta'] ?? '',
            'pincodes' => ['mode' => $pincodeMode, 'list' => $list],
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $data = $this->all();
            if (($data['pincodes']['mode'] ?? 'all') !== 'all' && ShippingSettings::pincodeList((string) ($data['pincodes']['list'] ?? '')) === []) {
                $validator->errors()->add('pincodes.list', 'Add at least one pincode, like 302001 or 3020* for every pincode starting 3020.');
            }
            if (($data['rates']['type'] ?? 'flat') === 'weight' && ($data['rates']['slabs'] ?? []) === []) {
                $validator->errors()->add('rates.slabs', 'Add at least one weight band.');
            }
            if (($data['mode'] ?? 'own') === 'platform' && empty($data['origin_state'])) {
                $validator->errors()->add('origin_state', 'Choose the state you ship from: Studio shipping charges less within it.');
            }
        });
    }
}
