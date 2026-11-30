<?php

namespace App\Services;

use App\Enums\CheckoutChannel;
use App\Enums\OrderStatus;
use App\Exceptions\Orders\InvalidOrderTransitionException;
use App\Exceptions\Orders\OrderDomainException;
use App\Exceptions\Orders\OrderIdempotencyConflictException;
use App\Exceptions\Orders\WhatsAppCheckoutException;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

class OrderService
{
    /**
     * Limite máximo representável em `decimal(10, 2)` em centavos (`99.999.999,99`).
     */
    public const MAX_DECIMAL_10_2_CENTS = 9_999_999_99;

    private const ORDER_NUMBER_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const CART_IDEMPOTENCY_SNAPSHOTS_KEY = 'cart.idempotency_snapshots';

    private const GUEST_ORDER_TOKENS_SESSION_KEY = 'checkout.guest_tokens';

    private const BUYER_SCOPE_TOKEN_SESSION_KEY = 'checkout.buyer_scope_token';

    public function __construct(
        private readonly SessionManager $sessionManager,
        private readonly WhatsAppCheckoutService $whatsAppCheckoutService,
        private readonly Encrypter $encrypter,
    ) {}

    /**
     * Inicializa e persiste o token de escopo do comprador visitante na sessão (ex.: durante `GET /checkout`),
     * garantindo recuperação determinística do pedido mesmo se ocorrer falha após o commit do `POST /checkout`.
     */
    public function ensureBuyerScopeInitialized(): string
    {
        return $this->resolveBuyerScopeKey(null, null, null, true);
    }

    /**
     * Verifica se já existe um pedido commitado para a `idempotency_key` informada,
     * validando escopo do comprador e hash do payload original (útil em replays pós-limpeza de carrinho).
     *
     * @param  array<string, mixed>  $payload
     */
    public function findExistingReplayOrder(
        array $payload,
        ?User $buyer = null,
        ?string $buyerSessionId = null,
    ): ?Order {
        $normalizedData = $this->normalizeAndValidateOrderPayload($payload);
        $idempotencyKey = $normalizedData['idempotency_key'];

        if ($idempotencyKey === null) {
            return null;
        }

        $consolidatedItems = $this->consolidateAndValidateItems(
            $payload['items'] ?? [],
            (bool) ($payload['require_price_confirmation'] ?? false)
        );

        $scopeKey = $this->resolveBuyerScopeKey(
            $buyer,
            $buyerSessionId,
            $normalizedData['buyer_context'],
            true
        );
        $payloadHash = $this->computeIdempotencyPayloadHash($normalizedData, $consolidatedItems);

        $existing = $this->resolveExistingIdempotentOrder($idempotencyKey, $scopeKey, $payloadHash);

        if ($existing instanceof Order && $existing->user_id === null) {
            $existing->setPlainGuestToken($this->recoverGuestTokenForOrder($existing, $scopeKey, $idempotencyKey));
        }

        return $existing;
    }

    /**
     * Cria um pedido pelo canal WhatsApp com reserva imediata de estoque, snapshots imutáveis,
     * token visitante (>= 256 bits) e idempotência vinculada ao contexto do comprador.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createWhatsAppOrder(
        array $payload,
        ?User $buyer = null,
        ?string $buyerSessionId = null,
        array $legalRecord = [],
    ): Order {
        $this->assertRequestedChannelAllowed($payload['checkout_channel'] ?? CheckoutChannel::WhatsApp);

        $normalizedData = $this->normalizeAndValidateOrderPayload($payload);
        $consolidatedItems = $this->consolidateAndValidateItems(
            $payload['items'] ?? [],
            (bool) ($payload['require_price_confirmation'] ?? false)
        );

        $maxDistinct = max(1, (int) config('store.orders.max_distinct_items_per_order', 25));
        $maxUnits = max(1, (int) config('store.orders.max_units_per_order', 50));

        if (count($consolidatedItems) > $maxDistinct) {
            throw new OrderDomainException("Limite máximo de {$maxDistinct} itens distintos por pedido excedido.");
        }

        $totalRequestedUnits = array_sum(array_column($consolidatedItems, 'quantity'));
        if ($totalRequestedUnits > $maxUnits) {
            throw new OrderDomainException("Limite máximo de {$maxUnits} unidades por pedido excedido.");
        }

        $idempotencyKey = $normalizedData['idempotency_key'];
        $scopeKey = $this->resolveBuyerScopeKey(
            $buyer,
            $buyerSessionId,
            $normalizedData['buyer_context'],
            $idempotencyKey !== null
        );
        $payloadHash = $this->computeIdempotencyPayloadHash($normalizedData, $consolidatedItems);

        if ($idempotencyKey !== null) {
            $existing = $this->resolveExistingIdempotentOrder($idempotencyKey, $scopeKey, $payloadHash);
            if ($existing !== null) {
                if ($existing->user_id === null) {
                    $existing->setPlainGuestToken($this->recoverGuestTokenForOrder($existing, $scopeKey, $idempotencyKey));
                }

                return $existing;
            }
        }

        if (! (bool) config('store.checkout.whatsapp_enabled', true)) {
            throw new OrderDomainException('A finalização de pedidos pelo WhatsApp está temporariamente indisponível.');
        }

        try {
            $this->whatsAppCheckoutService->resolveValidatedDestinationNumber();
        } catch (WhatsAppCheckoutException $exception) {
            throw new OrderDomainException($exception->getMessage(), 0, $exception);
        }

        $plainGuestToken = null;
        if ($buyer === null) {
            $plainGuestToken = ($idempotencyKey !== null && $scopeKey !== 'guest:stateless')
                ? $this->deriveDeterministicGuestToken($scopeKey, $idempotencyKey)
                : bin2hex(random_bytes(32));
        }

        try {
            $order = $this->runWithBuyerConcurrencyLock(
                $buyer,
                $scopeKey,
                fn (): Order => DB::transaction(function () use (
                    $normalizedData,
                    $consolidatedItems,
                    $buyer,
                    $idempotencyKey,
                    $scopeKey,
                    $payloadHash,
                    $plainGuestToken,
                    $legalRecord,
                ): Order {
                    $variantIds = array_keys($consolidatedItems);

                    // 1. Lock pessimista em ordem determinística (variant_id ASC) como primeira operação da transação
                    $lockedVariants = ProductVariant::withTrashed()
                        ->whereIn('id', $variantIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    if ($idempotencyKey !== null) {
                        $existingAfterVariantLock = $this->resolveExistingIdempotentOrder(
                            $idempotencyKey,
                            $scopeKey,
                            $payloadHash,
                            lockingRead: true
                        );
                        if ($existingAfterVariantLock !== null) {
                            return $existingAfterVariantLock;
                        }
                    }

                    $this->enforcePendingOrdersLimit($buyer, $scopeKey);

                    if ($lockedVariants->count() !== count($variantIds)) {
                        throw new OrderDomainException('Uma ou mais variações selecionadas não existem.');
                    }

                    $productIds = $lockedVariants->pluck('product_id')->unique()->values()->all();
                    sort($productIds, SORT_NUMERIC);

                    // 2. Leitura bloqueante compartilhada (FOR SHARE) em produtos (product_id ASC)
                    $lockedProducts = Product::withTrashed()
                        ->whereIn('id', $productIds)
                        ->orderBy('id')
                        ->sharedLock()
                        ->get()
                        ->keyBy('id');

                    $categoryIds = $lockedProducts->pluck('category_id')->unique()->values()->all();
                    sort($categoryIds, SORT_NUMERIC);

                    // 3. Leitura bloqueante compartilhada (FOR SHARE) em categorias (category_id ASC)
                    $lockedCategories = Category::withTrashed()
                        ->whereIn('id', $categoryIds)
                        ->orderBy('id')
                        ->sharedLock()
                        ->get()
                        ->keyBy('id');

                    $subtotalCents = 0;
                    $snapshots = [];

                    foreach ($consolidatedItems as $variantId => $itemSpec) {
                        /** @var ProductVariant $variant */
                        $variant = $lockedVariants->get($variantId);
                        $product = $lockedProducts->get($variant->product_id);
                        $category = $product instanceof Product
                            ? $lockedCategories->get($product->category_id)
                            : null;

                        if (
                            ! $variant->is_active
                            || $variant->trashed()
                            || ! $product instanceof Product
                            || ! $product->is_active
                            || $product->trashed()
                            || ! $category instanceof Category
                            || ! $category->is_active
                            || $category->trashed()
                        ) {
                            throw new OrderDomainException(
                                'Um ou mais itens selecionados não estão mais disponíveis para venda.'
                            );
                        }

                        $quantity = $itemSpec['quantity'];

                        if ($variant->stock_quantity < $quantity) {
                            throw new OrderDomainException(
                                "Estoque insuficiente para \"{$product->name} ({$variant->label})\". Disponível: {$variant->stock_quantity}."
                            );
                        }

                        $livePriceString = $variant->price_override !== null
                            ? $variant->price_override
                            : $product->base_price;

                        if ($livePriceString === null) {
                            throw new OrderDomainException("Preço indisponível para \"{$product->name}\".");
                        }

                        $unitPriceCents = CartService::decimalToCents($livePriceString);

                        if (
                            $itemSpec['expected_unit_price_cents'] !== null
                            && $itemSpec['expected_unit_price_cents'] !== $unitPriceCents
                        ) {
                            throw new OrderDomainException(
                                "O preço de \"{$product->name} ({$variant->label})\" foi alterado. Confirme o valor atualizado antes de concluir."
                            );
                        }

                        if (
                            $unitPriceCents > self::MAX_DECIMAL_10_2_CENTS
                            || $unitPriceCents > intdiv(PHP_INT_MAX, $quantity)
                        ) {
                            throw new OrderDomainException('O valor unitário ou subtotal do item excede o limite permitido.');
                        }

                        $lineTotalCents = $unitPriceCents * $quantity;

                        if (
                            $lineTotalCents > self::MAX_DECIMAL_10_2_CENTS
                            || $subtotalCents > (self::MAX_DECIMAL_10_2_CENTS - $lineTotalCents)
                        ) {
                            throw new OrderDomainException(
                                'O valor total do pedido excede o limite máximo suportado (R$ 99.999.999,99).'
                            );
                        }

                        $subtotalCents += $lineTotalCents;

                        $snapshots[] = [
                            'product_variant_id' => $variant->id,
                            'product_name' => $product->name,
                            'variant_label' => $variant->label,
                            'sku' => $variant->sku,
                            'unit_price' => CartService::centsToDecimal($unitPriceCents),
                            'quantity' => $quantity,
                            'line_total' => CartService::centsToDecimal($lineTotalCents),
                        ];
                    }

                    $now = now();

                    // 4. Reserva imediata de estoque (ordem determinística variant_id ASC)
                    foreach ($consolidatedItems as $variantId => $itemSpec) {
                        /** @var ProductVariant $variant */
                        $variant = $lockedVariants->get($variantId);
                        $remainingStock = $variant->stock_quantity - $itemSpec['quantity'];

                        ProductVariant::withTrashed()
                            ->whereKey($variantId)
                            ->update([
                                'stock_quantity' => $remainingStock,
                                'updated_at' => $now,
                            ]);
                    }

                    $shippingCents = 0;
                    $totalCents = $subtotalCents + $shippingCents;
                    $reservationHours = max(1, (int) config('store.orders.reservation_hours', 24));
                    $guestTokenTtlDays = max(1, (int) config('store.orders.guest_token_ttl_days', 30));

                    $persistedScopeKey = $idempotencyKey !== null || $scopeKey !== 'guest:stateless'
                        ? $scopeKey
                        : null;

                    $order = $this->insertOrderWithUniqueNumber([
                        'user_id' => $buyer?->id,
                        'idempotency_scope_key' => $persistedScopeKey,
                        'idempotency_key' => $idempotencyKey,
                        'idempotency_payload_hash' => $idempotencyKey !== null ? $payloadHash : null,
                        'guest_token_hash' => $plainGuestToken !== null ? hash('sha256', $plainGuestToken) : null,
                        'guest_token_expires_at' => $plainGuestToken !== null ? $now->copy()->addDays($guestTokenTtlDays) : null,
                        'guest_token_revoked_at' => null,
                        'customer_name' => $normalizedData['customer_name'],
                        'customer_email' => $normalizedData['customer_email'],
                        'customer_phone' => $normalizedData['customer_phone'],
                        'shipping_zip' => $normalizedData['shipping_zip'],
                        'shipping_street' => $normalizedData['shipping_street'],
                        'shipping_number' => $normalizedData['shipping_number'],
                        'shipping_complement' => $normalizedData['shipping_complement'],
                        'shipping_neighborhood' => $normalizedData['shipping_neighborhood'],
                        'shipping_city' => $normalizedData['shipping_city'],
                        'shipping_state' => $normalizedData['shipping_state'],
                        'checkout_channel' => CheckoutChannel::WhatsApp,
                        'status' => OrderStatus::AwaitingWhatsApp,
                        'subtotal_amount' => CartService::centsToDecimal($subtotalCents),
                        'shipping_amount' => CartService::centsToDecimal($shippingCents),
                        'total_amount' => CartService::centsToDecimal($totalCents),
                        'stock_reserved_at' => $now,
                        'reserved_until' => $now->copy()->addHours($reservationHours),
                        'stock_restored_at' => null,
                        'whatsapp_sent_at' => null,
                        'paid_at' => null,
                        'cancelled_at' => null,
                        'cancellation_reason' => null,
                        'notes' => $normalizedData['notes'],
                        ...array_intersect_key($legalRecord, array_flip(['terms_version', 'terms_accepted_at', 'privacy_version', 'privacy_acknowledged_at'])),
                    ], $now);

                    $rowsToInsert = array_map(
                        static fn (array $snapshot): array => $snapshot + [
                            'order_id' => $order->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ],
                        $snapshots
                    );

                    OrderItem::query()->insert($rowsToInsert);

                    return $order->load('items');
                }, attempts: 3),
            );

            if ($order->wasRecentlyCreated && $plainGuestToken !== null) {
                $this->rememberSessionGuestToken($order->id, $plainGuestToken);
                $order->setPlainGuestToken($plainGuestToken);
            } elseif ($order->user_id === null) {
                $order->setPlainGuestToken($this->recoverGuestTokenForOrder($order, $scopeKey, $idempotencyKey));
            }

            return $order;
        } catch (UniqueConstraintViolationException $exception) {
            if ($idempotencyKey !== null) {
                $existingAfterRace = $this->resolveExistingIdempotentOrder($idempotencyKey, $scopeKey, $payloadHash);
                if ($existingAfterRace !== null) {
                    if ($existingAfterRace->user_id === null) {
                        $existingAfterRace->setPlainGuestToken(
                            $this->recoverGuestTokenForOrder($existingAfterRace, $scopeKey, $idempotencyKey)
                        );
                    }

                    return $existingAfterRace;
                }
            }

            throw $exception;
        }
    }

    /**
     * Cria um pedido WhatsApp consumindo os itens atuais do CartService sob proteção de lock,
     * suportando replay idempotente mesmo após a limpeza do carrinho sem apagar itens posteriores.
     *
     * @param  array<string, mixed>  $customerAndShippingPayload
     */
    public function createWhatsAppOrderFromCart(
        CartService $cartService,
        array $customerAndShippingPayload,
        ?User $buyer = null,
        bool $clearCartOnSuccess = true,
    ): Order {
        return $cartService->runWithinCartLock(function () use (
            $cartService,
            $customerAndShippingPayload,
            $buyer,
            $clearCartOnSuccess,
        ): Order {
            $session = $this->sessionManager->driver();
            $rawIdempotencyKey = isset($customerAndShippingPayload['idempotency_key']) && is_scalar($customerAndShippingPayload['idempotency_key'])
                ? trim((string) $customerAndShippingPayload['idempotency_key'])
                : '';

            // Replay idempotente seguro mesmo após limpeza ou nova adição no carrinho
            if ($rawIdempotencyKey !== '') {
                $storedSnapshots = (array) $session->get(self::CART_IDEMPOTENCY_SNAPSHOTS_KEY, []);
                if (isset($storedSnapshots[$rawIdempotencyKey]['items']) && is_array($storedSnapshots[$rawIdempotencyKey]['items'])) {
                    $replayPayload = $customerAndShippingPayload;
                    $replayPayload['items'] = $storedSnapshots[$rawIdempotencyKey]['items'];
                    $replayPayload['require_price_confirmation'] = true;

                    $existingReplay = $this->findExistingReplayOrder($replayPayload, $buyer);
                    if ($existingReplay !== null) {
                        return $existingReplay;
                    }
                }
            }

            $items = $cartService->checkoutItemsPayload();

            if ($items === []) {
                throw new OrderDomainException('O carrinho está vazio.');
            }

            $snapshotHashBeforeOrder = $cartService->computePriceSnapshotHash();

            $payload = $customerAndShippingPayload;
            $payload['items'] = $items;
            $payload['require_price_confirmation'] = true;

            $order = $this->createWhatsAppOrder(
                payload: $payload,
                buyer: $buyer,
            );

            if ($rawIdempotencyKey !== '') {
                $storedSnapshots = (array) $session->get(self::CART_IDEMPOTENCY_SNAPSHOTS_KEY, []);
                $storedSnapshots[$rawIdempotencyKey] = [
                    'items' => $items,
                    'created_at' => time(),
                ];

                if (count($storedSnapshots) > 10) {
                    $storedSnapshots = array_slice($storedSnapshots, -10, null, true);
                }

                $session->put(self::CART_IDEMPOTENCY_SNAPSHOTS_KEY, $storedSnapshots);
            }

            if ($clearCartOnSuccess && $order->wasRecentlyCreated) {
                $cartService->clearIfMatchesSnapshot($snapshotHashBeforeOrder);
            }

            return $order;
        });
    }

    /**
     * Confirma manualmente o pagamento sem nova baixa de estoque.
     * Se a reserva já estiver vencida (mesmo sem execução prévia do scheduler),
     * persiste a expiração e a restauração de estoque sem rollback e rejeita a confirmação.
     */
    public function confirmPayment(Order|int $order, ?CarbonInterface $referenceTime = null): Order
    {
        $orderId = $order instanceof Order ? $order->id : $order;
        $now = $referenceTime ?? now();

        /** @var array{expired: bool, order: Order|null} $outcome */
        $outcome = DB::transaction(function () use ($orderId, $now): array {
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === OrderStatus::Paid) {
                return [
                    'expired' => false,
                    'order' => $lockedOrder->load('items'),
                ];
            }

            if (! in_array($lockedOrder->status, [OrderStatus::AwaitingWhatsApp, OrderStatus::PendingPayment], true)) {
                throw new InvalidOrderTransitionException(
                    "Não é permitido confirmar pagamento de um pedido com status [{$lockedOrder->status->value}]."
                );
            }

            // Bloqueia confirmação de reserva já vencida independentemente do scheduler,
            // persistindo a expiração/restauração antes de lançar exceção fora da transação.
            if ($lockedOrder->reserved_until !== null && $lockedOrder->reserved_until->lte($now)) {
                $this->applyExpirationOnLockedOrder($lockedOrder, $now);

                return [
                    'expired' => true,
                    'order' => null,
                ];
            }

            $lockedOrder->status = OrderStatus::Paid;
            $lockedOrder->paid_at = $now;
            $lockedOrder->reserved_until = null;
            $lockedOrder->save();

            return [
                'expired' => false,
                'order' => $lockedOrder->load('items'),
            ];
        }, attempts: 3);

        if ($outcome['expired'] === true) {
            throw new InvalidOrderTransitionException(
                'Não é possível confirmar o pagamento: a reserva deste pedido venceu e o estoque foi restaurado.'
            );
        }

        /** @var Order $confirmedOrder */
        $confirmedOrder = $outcome['order'];

        return $confirmedOrder;
    }

    /**
     * Cancela um pedido pendente restaurando o estoque reservado exatamente uma vez.
     */
    public function cancelOrder(Order|int $order, string $reason = 'Pedido cancelado.'): Order
    {
        $orderId = $order instanceof Order ? $order->id : $order;
        $cleanReason = trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : 'Pedido cancelado.';

        return DB::transaction(function () use ($orderId, $cleanReason): Order {
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === OrderStatus::Cancelled) {
                return $lockedOrder->load('items');
            }

            if (! in_array($lockedOrder->status, [OrderStatus::AwaitingWhatsApp, OrderStatus::PendingPayment], true)) {
                throw new InvalidOrderTransitionException(
                    "Cancelamento não permitido para pedidos com status [{$lockedOrder->status->value}]."
                );
            }

            $now = now();
            $this->restoreReservedStockOnce($lockedOrder, $now);

            $lockedOrder->status = OrderStatus::Cancelled;
            $lockedOrder->reserved_until = null;
            $lockedOrder->cancelled_at = $now;
            $lockedOrder->cancellation_reason = $cleanReason;
            $lockedOrder->save();

            return $lockedOrder->load('items');
        }, attempts: 3);
    }

    /**
     * Expira um pedido cuja reserva venceu, de maneira transacional, idempotente e segura contra corrida.
     */
    public function expireOrder(Order|int $order, ?CarbonInterface $referenceTime = null): bool
    {
        $orderId = $order instanceof Order ? $order->id : $order;
        $cutoff = $referenceTime ?? now();

        return DB::transaction(function () use ($orderId, $cutoff): bool {
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder instanceof Order) {
                return false;
            }

            if (! in_array($lockedOrder->status, [OrderStatus::AwaitingWhatsApp, OrderStatus::PendingPayment], true)) {
                return false;
            }

            if ($lockedOrder->reserved_until === null || $lockedOrder->reserved_until->gt($cutoff)) {
                return false;
            }

            $this->applyExpirationOnLockedOrder($lockedOrder, now());

            return true;
        }, attempts: 3);
    }

    /**
     * Processa em lotes todas as reservas vencidas de forma idempotente.
     */
    public function expireOverdueReservations(int $batchSize = 100, ?CarbonInterface $referenceTime = null): int
    {
        $chunkSize = max(1, min(500, $batchSize));
        $cutoff = $referenceTime ?? now();
        $expiredCount = 0;
        $lastProcessedId = 0;

        while (true) {
            $candidateIds = Order::query()
                ->overdueReservations($cutoff)
                ->where('id', '>', $lastProcessedId)
                ->orderBy('id')
                ->limit($chunkSize)
                ->pluck('id')
                ->all();

            if ($candidateIds === []) {
                break;
            }

            foreach ($candidateIds as $orderId) {
                $lastProcessedId = (int) $orderId;

                if ($this->expireOrder((int) $orderId, $cutoff)) {
                    $expiredCount++;
                }
            }
        }

        return $expiredCount;
    }

    public function markAsShipped(Order|int $order, ?string $trackingCode = null): Order
    {
        $orderId = $order instanceof Order ? $order->id : $order;

        return DB::transaction(function () use ($orderId, $trackingCode): Order {
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === OrderStatus::Shipped) {
                if ($trackingCode !== null && trim($trackingCode) !== '') {
                    $lockedOrder->tracking_code = mb_substr(trim($trackingCode), 0, 80);
                    $lockedOrder->save();
                }

                return $lockedOrder->load('items');
            }

            if ($lockedOrder->status !== OrderStatus::Paid) {
                throw new InvalidOrderTransitionException(
                    "Apenas pedidos pagos podem ser marcados como enviados (atual: [{$lockedOrder->status->value}])."
                );
            }

            $lockedOrder->status = OrderStatus::Shipped;
            if ($trackingCode !== null && trim($trackingCode) !== '') {
                $lockedOrder->tracking_code = mb_substr(trim($trackingCode), 0, 80);
            }
            $lockedOrder->save();

            return $lockedOrder->load('items');
        }, attempts: 3);
    }

    public function markAsDelivered(Order|int $order): Order
    {
        $orderId = $order instanceof Order ? $order->id : $order;

        return DB::transaction(function () use ($orderId): Order {
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === OrderStatus::Delivered) {
                return $lockedOrder->load('items');
            }

            if ($lockedOrder->status !== OrderStatus::Shipped) {
                throw new InvalidOrderTransitionException(
                    "Apenas pedidos enviados podem ser marcados como entregues (atual: [{$lockedOrder->status->value}])."
                );
            }

            $lockedOrder->status = OrderStatus::Delivered;
            $lockedOrder->save();

            return $lockedOrder->load('items');
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function transitionStatus(Order|int $order, OrderStatus $targetStatus, array $context = []): Order
    {
        return match ($targetStatus) {
            OrderStatus::Paid => $this->confirmPayment($order),
            OrderStatus::Shipped => $this->markAsShipped(
                $order,
                isset($context['tracking_code']) ? (string) $context['tracking_code'] : null
            ),
            OrderStatus::Delivered => $this->markAsDelivered($order),
            OrderStatus::Cancelled => $this->cancelOrder(
                $order,
                isset($context['reason']) ? (string) $context['reason'] : 'Pedido cancelado.'
            ),
            OrderStatus::AwaitingWhatsApp, OrderStatus::PendingPayment => throw new InvalidOrderTransitionException(
                "Não é permitido retornar um pedido para o status pendente [{$targetStatus->value}]."
            ),
        };
    }

    /**
     * Consulta segura de pedido visitante exclusivamente por token criptográfico (>= 256 bits).
     */
    public function findOrderByGuestToken(#[SensitiveParameter] string $plainToken, ?CarbonInterface $referenceTime = null): ?Order
    {
        $normalized = strtolower(trim($plainToken));

        if (strlen($normalized) !== 64 || ! ctype_xdigit($normalized)) {
            return null;
        }

        $tokenHash = hash('sha256', $normalized);
        $now = $referenceTime ?? now();

        $order = Order::query()
            ->whereNull('user_id')
            ->where('guest_token_hash', $tokenHash)
            ->first();

        if (! $order instanceof Order || $order->guest_token_hash === null) {
            return null;
        }

        if (! hash_equals($order->guest_token_hash, $tokenHash)) {
            return null;
        }

        if ($order->guest_token_revoked_at !== null) {
            return null;
        }

        if ($order->guest_token_expires_at === null || $order->guest_token_expires_at->lte($now)) {
            return null;
        }

        return $order->load('items');
    }

    /**
     * Lista paginada de pedidos para o painel administrativo com busca e filtros determinísticos.
     *
     * @param  array{q?: string|null, status?: string|null, channel?: string|null}  $filters
     */
    public function paginateAdminOrders(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = Order::query()
            ->with(['user:id,name,email'])
            ->withCount('items');

        $search = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function (Builder $builder) use ($escaped): void {
                $builder->where('order_number', 'like', "%{$escaped}%")
                    ->orWhere('customer_name', 'like', "%{$escaped}%")
                    ->orWhere('customer_email', 'like', "%{$escaped}%")
                    ->orWhere('tracking_code', 'like', "%{$escaped}%");
            });
        }

        if (! empty($filters['status']) && OrderStatus::tryFrom((string) $filters['status']) !== null) {
            $query->withStatus((string) $filters['status']);
        }

        if (! empty($filters['channel']) && CheckoutChannel::tryFrom((string) $filters['channel']) !== null) {
            $query->byChannel((string) $filters['channel']);
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function updateTrackingCode(Order|int $order, ?string $trackingCode): Order
    {
        $orderId = $order instanceof Order ? $order->id : $order;
        $cleanTracking = $trackingCode !== null ? trim($trackingCode) : '';
        $normalizedTracking = $cleanTracking !== '' ? mb_substr($cleanTracking, 0, 80) : null;

        return DB::transaction(function () use ($orderId, $normalizedTracking): Order {
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedOrder->status, [OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Delivered], true)) {
                throw new InvalidOrderTransitionException(
                    "Não é permitido definir rastreio para pedidos com status [{$lockedOrder->status->value}]."
                );
            }

            $lockedOrder->tracking_code = $normalizedTracking;
            $lockedOrder->save();

            return $lockedOrder->load('items');
        }, attempts: 3);
    }

    public function updateInternalNotes(Order|int $order, ?string $internalNotes): Order
    {
        $orderId = $order instanceof Order ? $order->id : $order;
        $cleanNotes = $internalNotes !== null ? trim($internalNotes) : '';
        $normalizedNotes = $cleanNotes !== '' ? mb_substr($cleanNotes, 0, 2000) : null;

        return DB::transaction(function () use ($orderId, $normalizedNotes): Order {
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedOrder->forceFill([
                'internal_notes' => $normalizedNotes,
            ])->save();

            return $lockedOrder;
        }, attempts: 3);
    }

    /**
     * Revoga imediatamente o token público de acompanhamento de um pedido visitante.
     */
    public function revokeGuestAccessToken(Order|int $order): Order
    {
        $orderId = $order instanceof Order ? $order->id : $order;

        return DB::transaction(function () use ($orderId): Order {
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->user_id !== null || $lockedOrder->guest_token_hash === null) {
                throw new OrderDomainException(
                    'Apenas pedidos de visitantes com token ativo podem ter acesso público revogado.'
                );
            }

            if ($lockedOrder->guest_token_revoked_at === null) {
                $lockedOrder->forceFill([
                    'guest_token_revoked_at' => now(),
                ])->save();
            }

            return $lockedOrder;
        }, attempts: 3);
    }

    public function recoverSessionGuestToken(int $orderId): ?string
    {
        $stored = (array) $this->sessionManager->driver()->get(self::GUEST_ORDER_TOKENS_SESSION_KEY, []);
        $encrypted = $stored[$orderId] ?? null;

        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }
    }

    private function rememberSessionGuestToken(int $orderId, #[SensitiveParameter] string $plainToken): void
    {
        $session = $this->sessionManager->driver();
        $stored = (array) $session->get(self::GUEST_ORDER_TOKENS_SESSION_KEY, []);
        $stored[$orderId] = Crypt::encryptString($plainToken);

        if (count($stored) > 10) {
            $stored = array_slice($stored, -10, null, true);
        }

        $session->put(self::GUEST_ORDER_TOKENS_SESSION_KEY, $stored);
    }

    /**
     * Recupera o token visitante legítimo para o mesmo comprador em caso de retry ou falha
     * entre commit do pedido e persistência da sessão, sem rotacionar `guest_token_hash`
     * e respeitando expiração e revogação explícita.
     */
    private function recoverGuestTokenForOrder(
        Order $order,
        ?string $scopeKey = null,
        ?string $idempotencyKey = null,
    ): ?string {
        if ($order->user_id !== null || $order->guest_token_hash === null) {
            return null;
        }

        if ($order->guest_token_revoked_at !== null) {
            return null;
        }

        if ($order->guest_token_expires_at === null || $order->guest_token_expires_at->lte(now())) {
            return null;
        }

        $fromSession = $this->recoverSessionGuestToken($order->id);
        if (is_string($fromSession) && hash_equals($order->guest_token_hash, hash('sha256', $fromSession))) {
            return $fromSession;
        }

        if ($idempotencyKey !== null && $scopeKey !== null && $scopeKey !== 'guest:stateless') {
            $derived = $this->deriveDeterministicGuestToken($scopeKey, $idempotencyKey);
            if (hash_equals($order->guest_token_hash, hash('sha256', $derived))) {
                $this->rememberSessionGuestToken($order->id, $derived);

                return $derived;
            }
        }

        return null;
    }

    private function deriveDeterministicGuestToken(string $scopeKey, string $idempotencyKey): string
    {
        return hash_hmac(
            'sha256',
            "apratas925:guest-order-token:v1|{$scopeKey}|{$idempotencyKey}",
            $this->encrypter->getKey(),
        );
    }

    private function assertRequestedChannelAllowed(mixed $requestedChannel): void
    {
        $channelValue = $requestedChannel instanceof CheckoutChannel
            ? $requestedChannel->value
            : (is_scalar($requestedChannel) ? trim((string) $requestedChannel) : '');

        if ($channelValue === CheckoutChannel::MercadoPago->value) {
            if (! (bool) config('store.checkout.mercado_pago_enabled', false)) {
                throw new OrderDomainException('O pagamento online via Mercado Pago está desativado no momento.');
            }

            throw new OrderDomainException('Canal Mercado Pago não suportado por createWhatsAppOrder.');
        }

        if ($channelValue !== CheckoutChannel::WhatsApp->value) {
            throw new OrderDomainException('Canal de checkout inválido ou indisponível.');
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function runWithBuyerConcurrencyLock(?User $buyer, string $scopeKey, callable $callback): mixed
    {
        if (! $buyer instanceof User && $scopeKey === 'guest:stateless') {
            return $callback();
        }

        $actorKey = $buyer instanceof User ? "user:{$buyer->id}" : $scopeKey;
        $lockName = 'orders:buyer-pending:'.hash('sha256', $actorKey);

        try {
            return Cache::lock($lockName, 10)->block(10, $callback);
        } catch (LockTimeoutException) {
            throw new OrderDomainException(
                'Já existe uma finalização de pedido em andamento para sua sessão/conta. Aguarde alguns segundos.'
            );
        }
    }

    private function enforcePendingOrdersLimit(?User $buyer, string $scopeKey): void
    {
        $maxPending = max(1, (int) config('store.orders.max_pending_per_buyer', 5));

        if (! $buyer instanceof User && $scopeKey === 'guest:stateless') {
            return;
        }

        $query = Order::query()
            ->useWritePdo()
            ->whereIn('status', [
                OrderStatus::AwaitingWhatsApp->value,
                OrderStatus::PendingPayment->value,
            ])
            ->where(function ($q): void {
                $q->whereNull('reserved_until')
                    ->orWhere('reserved_until', '>', now());
            });

        if ($buyer instanceof User) {
            $query->where('user_id', $buyer->id);
        } else {
            $query->where('idempotency_scope_key', $scopeKey);
        }

        if ($query->count() >= $maxPending) {
            throw new OrderDomainException(
                "Você já possui o limite máximo de {$maxPending} pedidos pendentes aguardando confirmação."
            );
        }
    }

    private function applyExpirationOnLockedOrder(Order $lockedOrder, CarbonInterface $now): void
    {
        $this->restoreReservedStockOnce($lockedOrder, $now);

        $hours = max(1, (int) config('store.orders.reservation_hours', 24));
        $lockedOrder->status = OrderStatus::Cancelled;
        $lockedOrder->reserved_until = null;
        $lockedOrder->cancelled_at = $now;
        $lockedOrder->cancellation_reason = "Reserva expirada automaticamente após {$hours}h sem confirmação de pagamento.";
        $lockedOrder->save();
    }

    private function restoreReservedStockOnce(Order $lockedOrder, CarbonInterface $now): void
    {
        if ($lockedOrder->stock_reserved_at === null || $lockedOrder->stock_restored_at !== null) {
            return;
        }

        $items = $lockedOrder->items()->get();
        $quantitiesByVariant = [];

        foreach ($items as $item) {
            if ($item->product_variant_id !== null && $item->quantity > 0) {
                $variantId = (int) $item->product_variant_id;
                $quantitiesByVariant[$variantId] = ($quantitiesByVariant[$variantId] ?? 0) + (int) $item->quantity;
            }
        }

        if ($quantitiesByVariant !== []) {
            ksort($quantitiesByVariant, SORT_NUMERIC);

            $lockedVariants = ProductVariant::withTrashed()
                ->whereIn('id', array_keys($quantitiesByVariant))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($quantitiesByVariant as $variantId => $qtyToRestore) {
                $variant = $lockedVariants->get($variantId);

                if (! $variant instanceof ProductVariant) {
                    continue;
                }

                ProductVariant::withTrashed()
                    ->whereKey($variantId)
                    ->update([
                        'stock_quantity' => $variant->stock_quantity + $qtyToRestore,
                        'updated_at' => $now,
                    ]);
            }
        }

        $lockedOrder->stock_restored_at = $now;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function insertOrderWithUniqueNumber(array $attributes, CarbonInterface $now): Order
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidateNumber = $this->generateCandidateOrderNumber($now);

            if (Order::query()->where('order_number', $candidateNumber)->exists()) {
                continue;
            }

            try {
                $order = new Order;
                $order->forceFill(['order_number' => $candidateNumber] + $attributes);
                $order->save();

                return $order;
            } catch (UniqueConstraintViolationException $exception) {
                if (str_contains($exception->getMessage(), 'order_number')) {
                    continue;
                }

                throw $exception;
            }
        }

        throw new OrderDomainException('Não foi possível alocar um código único para o pedido.');
    }

    private function generateCandidateOrderNumber(CarbonInterface $now): string
    {
        $alphabet = self::ORDER_NUMBER_ALPHABET;
        $maxIndex = strlen($alphabet) - 1;
        $suffix = '';

        for ($i = 0; $i < 6; $i++) {
            $suffix .= $alphabet[random_int(0, $maxIndex)];
        }

        return sprintf('AP-%s-%s', $now->format('Ymd'), $suffix);
    }

    private function resolveExistingIdempotentOrder(
        string $idempotencyKey,
        string $scopeKey,
        string $payloadHash,
        bool $lockingRead = false,
    ): ?Order {
        $query = Order::query()
            ->useWritePdo()
            ->where('idempotency_key', $idempotencyKey);

        if ($lockingRead) {
            $query->sharedLock();
        }

        $existing = $query->first();

        if (! $existing instanceof Order) {
            return null;
        }

        if (
            $existing->idempotency_scope_key === null
            || ! hash_equals($existing->idempotency_scope_key, $scopeKey)
        ) {
            throw new OrderIdempotencyConflictException(
                'Chave de idempotência inválida para o contexto atual do comprador.'
            );
        }

        if (
            $existing->idempotency_payload_hash === null
            || ! hash_equals($existing->idempotency_payload_hash, $payloadHash)
        ) {
            throw new OrderIdempotencyConflictException(
                'Esta chave de idempotência já foi utilizada com dados de pedido divergentes.'
            );
        }

        return $existing->load('items');
    }

    private function resolveBuyerScopeKey(
        ?User $buyer,
        ?string $buyerSessionId,
        ?string $explicitContext,
        bool $requireScope,
    ): string {
        if ($buyer instanceof User) {
            return "user:{$buyer->id}";
        }

        if ($buyerSessionId !== null && trim($buyerSessionId) !== '') {
            return 'session:'.hash('sha256', trim($buyerSessionId));
        }

        if ($explicitContext !== null && trim($explicitContext) !== '') {
            return 'ctx:'.hash('sha256', trim($explicitContext));
        }

        $session = $this->sessionManager->driver();
        $scopeToken = $session->get(self::BUYER_SCOPE_TOKEN_SESSION_KEY);
        if (! is_string($scopeToken) || strlen($scopeToken) < 32) {
            $scopeToken = bin2hex(random_bytes(32));
            $session->put(self::BUYER_SCOPE_TOKEN_SESSION_KEY, $scopeToken);
        }

        return 'session-scope:'.hash('sha256', $scopeToken);
    }

    /**
     * @param  array<string, mixed>  $normalizedData
     * @param  array<int, array{quantity: int, expected_unit_price_cents: int|null}>  $consolidatedItems
     */
    private function computeIdempotencyPayloadHash(array $normalizedData, array $consolidatedItems): string
    {
        $canonical = [
            'channel' => CheckoutChannel::WhatsApp->value,
            'customer_name' => $normalizedData['customer_name'],
            'customer_email' => $normalizedData['customer_email'],
            'customer_phone' => $normalizedData['customer_phone'],
            'shipping_zip' => $normalizedData['shipping_zip'],
            'shipping_street' => $normalizedData['shipping_street'],
            'shipping_number' => $normalizedData['shipping_number'],
            'shipping_complement' => $normalizedData['shipping_complement'],
            'shipping_neighborhood' => $normalizedData['shipping_neighborhood'],
            'shipping_city' => $normalizedData['shipping_city'],
            'shipping_state' => $normalizedData['shipping_state'],
            'notes' => $normalizedData['notes'],
            'items' => $consolidatedItems,
        ];

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string|null>
     */
    private function normalizeAndValidateOrderPayload(array $payload): array
    {
        $requiredStrings = [
            'customer_name' => 150,
            'customer_email' => 150,
            'customer_phone' => 20,
            'shipping_zip' => 15,
            'shipping_street' => 180,
            'shipping_number' => 30,
            'shipping_neighborhood' => 100,
            'shipping_city' => 100,
            'shipping_state' => 2,
        ];

        $normalized = [];

        foreach ($requiredStrings as $field => $maxLength) {
            $value = isset($payload[$field]) && is_scalar($payload[$field])
                ? trim((string) $payload[$field])
                : '';

            if ($value === '' || mb_strlen($value) > $maxLength) {
                throw new OrderDomainException("Campo obrigatório inválido ou ausente: [{$field}].");
            }

            $normalized[$field] = $field === 'customer_email'
                ? mb_strtolower($value)
                : ($field === 'shipping_state' ? mb_strtoupper($value) : $value);
        }

        if (mb_strlen((string) $normalized['shipping_state']) !== 2) {
            throw new OrderDomainException('UF de entrega inválida (deve conter exatamente 2 caracteres).');
        }

        $complement = isset($payload['shipping_complement']) && is_scalar($payload['shipping_complement'])
            ? trim((string) $payload['shipping_complement'])
            : '';
        $normalized['shipping_complement'] = $complement !== '' ? mb_substr($complement, 0, 100) : null;

        $notes = isset($payload['notes']) && is_scalar($payload['notes'])
            ? trim((string) $payload['notes'])
            : '';
        $normalized['notes'] = $notes !== '' ? $notes : null;

        $idempotencyKey = isset($payload['idempotency_key']) && is_scalar($payload['idempotency_key'])
            ? trim((string) $payload['idempotency_key'])
            : '';

        if (mb_strlen($idempotencyKey) > 120) {
            throw new OrderDomainException('Chave de idempotência excede 120 caracteres.');
        }

        $normalized['idempotency_key'] = $idempotencyKey !== '' ? $idempotencyKey : null;

        $buyerContext = isset($payload['buyer_context']) && is_scalar($payload['buyer_context'])
            ? trim((string) $payload['buyer_context'])
            : '';
        $normalized['buyer_context'] = $buyerContext !== '' ? $buyerContext : null;

        return $normalized;
    }

    /**
     * @return array<int, array{quantity: int, expected_unit_price_cents: int|null}>
     */
    private function consolidateAndValidateItems(mixed $rawItems, bool $requirePriceConfirmation): array
    {
        if (! is_array($rawItems) || $rawItems === []) {
            throw new OrderDomainException('Não é possível criar um pedido sem itens.');
        }

        $consolidated = [];

        foreach ($rawItems as $entry) {
            if (! is_array($entry)) {
                throw new OrderDomainException('Formato de item do pedido inválido.');
            }

            $variantId = filter_var($entry['variant_id'] ?? $entry['product_variant_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($entry['quantity'] ?? null, FILTER_VALIDATE_INT);

            if (! is_int($variantId) || $variantId <= 0 || ! is_int($quantity) || $quantity <= 0) {
                throw new OrderDomainException('Item do pedido com variação ou quantidade inválida.');
            }

            $expectedCents = null;

            if (array_key_exists('expected_unit_price_cents', $entry) && $entry['expected_unit_price_cents'] !== null) {
                $validatedCents = filter_var($entry['expected_unit_price_cents'], FILTER_VALIDATE_INT);
                if (! is_int($validatedCents) || $validatedCents < 0) {
                    throw new OrderDomainException('Preço esperado inválido para o item.');
                }
                $expectedCents = $validatedCents;
            } elseif (isset($entry['expected_unit_price']) && is_scalar($entry['expected_unit_price'])) {
                try {
                    $expectedCents = CartService::decimalToCents((string) $entry['expected_unit_price']);
                } catch (\InvalidArgumentException) {
                    throw new OrderDomainException('Preço esperado em formato decimal inválido.');
                }
            } elseif ($requirePriceConfirmation) {
                throw new OrderDomainException('Confirmação de preço ausente para item do carrinho.');
            }

            if (! isset($consolidated[$variantId])) {
                $consolidated[$variantId] = [
                    'quantity' => $quantity,
                    'expected_unit_price_cents' => $expectedCents,
                ];

                continue;
            }

            if (
                $consolidated[$variantId]['expected_unit_price_cents'] !== null
                && $expectedCents !== null
                && $consolidated[$variantId]['expected_unit_price_cents'] !== $expectedCents
            ) {
                throw new OrderDomainException('Preços esperados conflitantes para a mesma variação.');
            }

            if ($consolidated[$variantId]['quantity'] > (PHP_INT_MAX - $quantity)) {
                throw new OrderDomainException('Quantidade acumulada inválida.');
            }

            $consolidated[$variantId]['quantity'] += $quantity;
            $consolidated[$variantId]['expected_unit_price_cents'] ??= $expectedCents;
        }

        ksort($consolidated, SORT_NUMERIC);

        return $consolidated;
    }
}
