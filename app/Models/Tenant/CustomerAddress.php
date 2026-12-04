<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    protected $fillable = ['customer_id', 'label', 'name', 'phone', 'line_1', 'line_2', 'city', 'state', 'postal_code', 'country', 'is_default'];

    protected $dateFormat = 'Y-m-d H:i:s';

    public const LABELS = ['home' => 'Home', 'work' => 'Work'];

    /** "Home", "Work" or the shopper's own name for it. */
    public function labelText(): string
    {
        $label = (string) $this->label;

        return self::LABELS[$label] ?? ($label === '' || $label === 'default' || $label === 'other' ? 'Address' : $label);
    }

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
