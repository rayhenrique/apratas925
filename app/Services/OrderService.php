<?php

namespace App\Services;

use App\Enums\CheckoutChannel;
use App\Enums\OrderStatus;
use App\Exceptions\Orders\InvalidOrderTransitionException;
use App\Exceptions\Orders\OrderDomainException;
use App\Exceptions\Orders\OrderIdempotencyConflictException;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\DB;

class OrderService
{
    /**
     * Limite máximo representável em `decimal(10, 2)` em centavos (`99.999.999,99`).
     */
    public const MAX_DECIMAL_10_2_CENTS = 9_999_999_99;

    private const ORDER_NUMBER_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly SessionManager $sessionManager,
    ) {}

    /**
     * Cria um pedido pelo canal WhatsApp com reserva imediata de estoque, snapshots imutáveis
     * e idempotência vinculada ao contexto do comprador.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createWhatsAppOrder(
        array $payload,
        ?User $buyer = null,
        ?string $buyerSessionId = null,
    ): Order {
        $normalizedData = $this->normalizeAndValidateOrderPayload($payload);
        $consolidatedItems = $this->consolidateAndValidateItems(
            $payload['items'] ?? [],
            (bool) ($payload['require_price_confirmation'] ?? false)
        );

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
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use (
                $normalizedData,
                $consolidatedItems,
                $buyer,
                $idempotencyKey,
                $scopeKey,
                $payloadHash,
            ): Order {
                $variantIds = array_keys($consolidatedItems);

                // 1. Lock pessimista em ordem determinística (variant_id ASC) como primeira operação da transação
                // Evita gap locks prévios no índice único de idempotency_key antes da serialização das variações.
                $lockedVariants = ProductVariant::withTrashed()
                    ->whereIn('id', $variantIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                // Revalida idempotência com leitura atual (FOR SHARE) já sob posse dos locks das variações,
                // cobrindo submissões concorrentes que aguardaram a transação vencedora finalizar (mesmo na última unidade).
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

                if ($lockedVariants->count() !== count($variantIds)) {
                    throw new OrderDomainException('Uma ou mais variações selecionadas não existem.');
                }

                $productIds = $lockedVariants->pluck('product_id')->unique()->values()->all();
                sort($productIds, SORT_NUMERIC);

                // 2. Leitura bloqueante compartilhada (FOR SHARE) em produtos (product_id ASC)
                // Impede corrida com edições administrativas concorrentes de preço/status sem serializar compradores distintos.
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

                $order = $this->insertOrderWithUniqueNumber([
                    'user_id' => $buyer?->id,
                    'idempotency_scope_key' => $idempotencyKey !== null ? $scopeKey : null,
                    'idempotency_key' => $idempotencyKey,
                    'idempotency_payload_hash' => $idempotencyKey !== null ? $payloadHash : null,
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
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($idempotencyKey !== null) {
                $existingAfterRace = $this->resolveExistingIdempotentOrder($idempotencyKey, $scopeKey, $payloadHash);
                if ($existingAfterRace !== null) {
                    return $existingAfterRace;
                }
            }

            throw $exception;
        }
    }

    /**
     * Cria um pedido WhatsApp consumindo os itens atuais do CartService sob proteção de lock,
     * exigindo confirmação prévia de eventuais mudanças de preço.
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
            $items = $cartService->checkoutItemsPayload();

            if ($items === []) {
                throw new OrderDomainException('O carrinho está vazio.');
            }

            $payload = $customerAndShippingPayload;
            $payload['items'] = $items;
            $payload['require_price_confirmation'] = true;

            $order = $this->createWhatsAppOrder(
                payload: $payload,
                buyer: $buyer,
                buyerSessionId: $this->sessionManager->driver()->getId() ?: null,
            );

            if ($clearCartOnSuccess) {
                $cartService->clear();
            }

            return $order;
        });
    }

    /**
     * Confirma manualmente o pagamento sem realizar nova baixa de estoque.
     */
    public function confirmPayment(Order|int $order): Order
    {
        $orderId = $order instanceof Order ? $order->id : $order;

        return DB::transaction(function () use ($orderId): Order {
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === OrderStatus::Paid) {
                return $lockedOrder->load('items');
            }

            if (! in_array($lockedOrder->status, [OrderStatus::AwaitingWhatsApp, OrderStatus::PendingPayment], true)) {
                throw new InvalidOrderTransitionException(
                    "Não é permitido confirmar pagamento de um pedido com status [{$lockedOrder->status->value}]."
                );
            }

            $lockedOrder->status = OrderStatus::Paid;
            $lockedOrder->paid_at = now();
            $lockedOrder->reserved_until = null;
            $lockedOrder->save();

            return $lockedOrder->load('items');
        });
    }

    /**
     * Cancela um pedido pendente restaurando o estoque reservado exatamente uma vez.
     * Pedidos pagos, enviados ou entregues não podem ser cancelados por este fluxo.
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
        });
    }

    /**
     * Expira um pedido cuja reserva venceu, de maneira transacional, idempotente e segura contra corrida com confirmação.
     * Retorna `true` se o pedido foi expirado nesta chamada ou `false` se já não era mais elegível.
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

            $now = now();
            $this->restoreReservedStockOnce($lockedOrder, $now);

            $hours = max(1, (int) config('store.orders.reservation_hours', 24));
            $lockedOrder->status = OrderStatus::Cancelled;
            $lockedOrder->reserved_until = null;
            $lockedOrder->cancelled_at = $now;
            $lockedOrder->cancellation_reason = "Reserva expirada automaticamente após {$hours}h sem confirmação de pagamento.";
            $lockedOrder->save();

            return true;
        });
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
        });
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
        });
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
     * Restaura o estoque reservado exatamente uma vez, incluindo variações soft-deleted,
     * adquirindo locks em ordem crescente de `product_variant_id`.
     */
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

        // Protege contra exposição de pedidos de terceiros (IDOR via idempotency_key)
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

        $activeSessionId = $this->sessionManager->driver()->getId();
        if (is_string($activeSessionId) && trim($activeSessionId) !== '') {
            return 'session:'.hash('sha256', trim($activeSessionId));
        }

        if ($requireScope) {
            throw new OrderDomainException(
                'Contexto do comprador obrigatório quando uma chave de idempotência é informada.'
            );
        }

        return 'guest:stateless';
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
