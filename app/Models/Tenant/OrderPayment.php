<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to pay an order with a gateway (design/notes/PAYMENTS.md §1). payload keeps the
 * gateway's last answer without secrets, for support.
 *
 * @property int $id
 * @property int $order_id
 * @property string $provider
 * @property string $mode
 * @property ?string $gateway_order_id
 * @property ?string $gateway_payment_id
 * @property int $amount_minor
 * @property string $currency
 * @property string $status
 * @property ?string $error
 * @property array $payload
 */
class OrderPayment extends Model
{
    public const STATUS_CREATED = 'created';
    public const STATUS_PAID = 'paid';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['order_id', 'provider', 'mode', 'gateway_order_id', 'gateway_payment_id', 'amount_minor', 'currency', 'status', 'error', 'payload'];

    protected $attributes = ['payload' => '{}', 'status' => 'created', 'currency' => 'INR', 'mode' => 'test'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'amount_minor' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}