<?php

declare(strict_types=1);

namespace App\Models;

use App\Billing\FeatureCatalog;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Something sold on top of a plan (App\Services\Billing\Addons). Without a feature it is a service done by hand. */
class BillingAddon extends Model
{
    use HasUuids;

    protected $table = 'billing_addons';

    protected $fillable = ['name', 'summary', 'feature_key', 'amount', 'repeats', 'monthly_minor', 'annual_minor', 'once_minor', 'most', 'category', 'active'];

    protected $attributes = ['repeats' => true, 'most' => 1, 'active' => false];

    protected $casts = ['amount' => 'integer', 'repeats' => 'boolean', 'monthly_minor' => 'integer', 'annual_minor' => 'integer', 'once_minor' => 'integer', 'most' => 'integer', 'active' => 'boolean'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }

    /** What one of it gives, in words. */
    public function gives(): string
    {
        return match (true) {
            $this->feature_key === null => 'A service you do by hand',
            $this->amount === null => FeatureCatalog::label($this->feature_key),
            default => FeatureCatalog::label($this->feature_key).': '.FeatureCatalog::formatLimit($this->feature_key, $this->amount).' more',
        };
    }
}
