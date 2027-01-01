<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    /** Same as the PostgreSQL grammar's format; set here so dates still cast after tenancy ends (admin views render on the central connection). */
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $casts = ['paid_at' => 'datetime', 'shipped_at' => 'datetime', 'delivered_at' => 'datetime', 'invoiced_at' => 'datetime', 'invoice_seller' => 'array', 'discount_minor' => 'integer', 'cod_fee_minor' => 'integer'];

    protected $fillable = [
        'order_number', 'customer_id', 'status', 'payment_status', 'payment_method',
        'payment_reference', 'subtotal_minor', 'shipping_minor', 'tax_minor', 'total_minor',
        'currency', 'shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city',
        'shipping_state', 'shipping_postal_code', 'shipping_country', 'notes',
        'cod_fee_minor', 'shipping_mode', 'payment_provider', 'paid_at', 'courier', 'tracking_number',
        'tracking_url', 'shipped_at', 'delivered_at', 'coupon_id', 'coupon_code', 'discount_minor',
    ];

    /** Online payment methods (design/notes/PAYMENTS.md §3). */
    public const ONLINE_METHODS = ['razorpay', 'stripe', 'phonepe', 'paytm'];

    public const PROVIDER_LABELS = [
        'razorpay' => 'Razorpay', 'stripe' => 'Stripe', 'phonepe' => 'PhonePe', 'paytm' => 'Paytm',
        'cod' => 'Cash on delivery', 'mock_gateway' => 'Test payment',
    ];

    /** Paid with a gateway (or waiting to be). */
    public function isOnline(): bool
    {
        return in_array((string) $this->payment_method, self::ONLINE_METHODS, true);
    }

    /** An online order the shopper still has to pay for. */
    public function awaitsPayment(): bool
    {
        return $this->isOnline() && $this->payment_status !== self::PAYMENT_PAID
            && ! in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_RETURNED], true);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class)->orderByDesc('created_at')->orderByDesc('id');
    }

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

    /** Orders the merchant still has to act on before they leave the shop. */
    public static function openStatuses(): array
    {
        return [self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_PROCESSING];
    }

    /** The steps an order takes after it is placed, in order. */
    public const FLOW = [
        self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_PROCESSING,
        self::STATUS_SHIPPED, self::STATUS_OUT_FOR_DELIVERY, self::STATUS_DELIVERED,
    ];

    /**
     * Where an order may go from $from: any later step (skipping is allowed), Cancelled until it
     * has shipped, Returned once it has left the shop. Cancelled and Returned are final.
     *
     * @return list<string>
     */
    public static function nextStatuses(string $from): array
    {
        $position = array_search($from, self::FLOW, true);
        if ($position === false) {
            return [];
        }
        $next = array_slice(self::FLOW, $position + 1);
        $next[] = $position <= array_search(self::STATUS_PROCESSING, self::FLOW, true)
            ? self::STATUS_CANCELLED
            : self::STATUS_RETURNED;

        return $next;
    }

    public function canMoveTo(string $status): bool
    {
        return in_array($status, self::nextStatuses((string) $this->status), true);
    }

    /** Paid at a gateway, so the money can go back the same way. */
    public function canBeRefunded(): bool
    {
        return $this->isOnline() && $this->payment_status === self::PAYMENT_PAID;
    }

    /** Cash on delivery is collected by hand, so the merchant records the payment. */
    public function canBeMarkedPaid(): bool
    {
        return $this->payment_method === 'cod'
            && $this->payment_status === self::PAYMENT_UNPAID
            && ! in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_RETURNED], true);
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

    /** The first line of the order, for a thumbnail in lists. */
    public function firstItem(): HasOne
    {
        return $this->hasOne(OrderItem::class)->oldestOfMany();
    }

    /** Newest first; entries written in the same second keep the order they were written in. */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * The entry's time comes from the app clock, like the order's own timestamps, not from the
     * column default (database server time), so "placed" and "since" read in the same zone.
     */
    public function addStatusEntry(string $status, ?string $note = null, ?string $changedBy = null): void
    {
        $entry = new OrderStatusHistory([
            'status' => $status,
            'note' => $note,
            'changed_by' => $changedBy,
        ]);
        $entry->created_at = $this->freshTimestamp();
        $this->statusHistory()->save($entry);
    }
}
