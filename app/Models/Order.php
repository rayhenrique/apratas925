<?php

namespace App\Models;

use App\Enums\CheckoutChannel;
use App\Enums\OrderStatus;
use App\Exceptions\Orders\OrderDomainException;
use Carbon\CarbonInterface;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use SensitiveParameter;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    private ?string $transientPlainGuestToken = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_number',
        'user_id',
        'customer_name',
        'customer_email',
        'customer_phone',
        'shipping_zip',
        'shipping_street',
        'shipping_number',
        'shipping_complement',
        'shipping_neighborhood',
        'shipping_city',
        'shipping_state',
        'checkout_channel',
        'status',
        'subtotal_amount',
        'shipping_amount',
        'total_amount',
        'tracking_code',
        'reserved_until',
        'whatsapp_sent_at',
        'paid_at',
        'cancelled_at',
        'cancellation_reason',
        'notes',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'idempotency_scope_key',
        'idempotency_key',
        'idempotency_payload_hash',
        'guest_token_hash',
        'internal_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'checkout_channel' => CheckoutChannel::class,
            'status' => OrderStatus::class,
            'subtotal_amount' => 'decimal:2',
            'shipping_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'guest_token_expires_at' => 'datetime',
            'guest_token_revoked_at' => 'datetime',
            'stock_reserved_at' => 'datetime',
            'reserved_until' => 'datetime',
            'stock_restored_at' => 'datetime',
            'whatsapp_sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'privacy_acknowledged_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new OrderDomainException('Pedidos não podem ser excluídos fisicamente.');
        });
    }

    public function setPlainGuestToken(#[SensitiveParameter] ?string $token): self
    {
        $this->transientPlainGuestToken = $token;

        return $this;
    }

    public function plainGuestToken(): ?string
    {
        return $this->transientPlainGuestToken;
    }

    /**
     * Evita exposição acidental de tokens transitórios em dumps/logs de exceção.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $info = (array) $this;
        unset($info["\0".self::class."\0transientPlainGuestToken"]);

        return $info;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<PaymentTransaction, $this>
     */
    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeWithStatus(Builder $query, OrderStatus|string $status): Builder
    {
        $value = $status instanceof OrderStatus ? $status->value : $status;

        return $query->where('status', $value);
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeByChannel(Builder $query, CheckoutChannel|string $channel): Builder
    {
        $value = $channel instanceof CheckoutChannel ? $channel->value : $channel;

        return $query->where('checkout_channel', $value);
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeOverdueReservations(Builder $query, ?CarbonInterface $referenceTime = null): Builder
    {
        $cutoff = $referenceTime ?? now();

        return $query
            ->whereIn('status', [
                OrderStatus::AwaitingWhatsApp->value,
                OrderStatus::PendingPayment->value,
            ])
            ->whereNotNull('reserved_until')
            ->where('reserved_until', '<=', $cutoff);
    }

    public function hasActiveStockReservation(): bool
    {
        return in_array($this->status, [OrderStatus::AwaitingWhatsApp, OrderStatus::PendingPayment], true)
            && $this->stock_reserved_at !== null
            && $this->stock_restored_at === null;
    }
}
