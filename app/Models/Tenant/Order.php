<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number', 'customer_id', 'status', 'payment_status', 'payment_method',
        'payment_reference', 'subtotal_minor', 'shipping_minor', 'tax_minor', 'total_minor',
        'currency', 'shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city',
        'shipping_state', 'shipping_postal_code', 'shipping_country', 'notes',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_RETURNED = 'returned';

    public const PAYMENT_UNPAID = 'unpaid';
    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_FAILED = 'failed';
    public const PAYMENT_REFUNDED = 'refunded';

    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_PROCESSING,
            self::STATUS_SHIPPED, self::STATUS_OUT_FOR_DELIVERY, self::STATUS_DELIVERED,
            self::STATUS_CANCELLED, self::STATUS_RETURNED,
        ];
    }

    public static function generateOrderNumber(): string
    {
        return 'ORD-' . strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 8));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderByDesc('created_at');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function addStatusEntry(string $status, ?string $note = null, ?string $changedBy = null): void
    {
        $this->statusHistory()->create([
            'status' => $status,
            'note' => $note,
            'changed_by' => $changedBy,
        ]);
    }
}
