<?php

namespace App\Services;

use App\Models\ProductVariant;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CartService
{
    private const SESSION_KEY = 'cart.items';

    /**
     * @var array<string, bool>
     */
    private array $heldSessionLocks = [];

    public function __construct(
        private readonly SessionManager $sessionManager,
    ) {}

    /**
     * Adiciona uma variação ao carrinho validando disponibilidade nos 3 níveis e estoque acumulado.
     * Não reserva nem baixa estoque no banco nesta etapa.
     *
     * @return array<string, mixed>
     */
    public function add(int $variantId, int $quantity = 1): array
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'A quantidade deve ser de pelo menos 1 unidade.',
            ]);
        }

        return $this->withSessionLock(function () use ($variantId, $quantity): array {
            $variant = ProductVariant::query()
                ->with(['product.category'])
                ->find($variantId);

            if (! $variant instanceof ProductVariant || ! $variant->isAvailableForSale(1)) {
                throw ValidationException::withMessages([
                    'product_variant_id' => 'Esta variação não está disponível para venda no momento.',
                ]);
            }

            $rawItems = $this->readRawSessionItems();
            $currentQuantity = (int) ($rawItems[$variantId]['quantity'] ?? 0);
            $accumulatedQuantity = $currentQuantity + $quantity;

            if (! $variant->hasStock($accumulatedQuantity)) {
                throw ValidationException::withMessages([
                    'quantity' => "Estoque insuficiente. Disponível: {$variant->stock_quantity} unidade(s).",
                ]);
            }

            $unitPrice = $variant->effective_price;
            if ($unitPrice === null) {
                throw ValidationException::withMessages([
                    'product_variant_id' => 'Preço da variação indisponível.',
                ]);
            }

            $rawItems[$variantId] = [
                'variant_id' => $variantId,
                'quantity' => $accumulatedQuantity,
                'added_unit_price_cents' => self::decimalToCents($unitPrice),
            ];

            $this->writeRawSessionItems($rawItems);

            return $this->buildSummary($rawItems);
        });
    }

    /**
     * Atualiza a quantidade de um item do carrinho. Quantidade 0 remove o item.
     *
     * @return array<string, mixed>
     */
    public function updateQuantity(int $variantId, int $quantity): array
    {
        if ($quantity < 0) {
            throw ValidationException::withMessages([
                'quantity' => 'A quantidade não pode ser negativa.',
            ]);
        }

        if ($quantity === 0) {
            return $this->remove($variantId);
        }

        return $this->withSessionLock(function () use ($variantId, $quantity): array {
            $rawItems = $this->readRawSessionItems();

            if (! array_key_exists($variantId, $rawItems)) {
                throw ValidationException::withMessages([
                    'product_variant_id' => 'Item não encontrado no carrinho.',
                ]);
            }

            $variant = ProductVariant::query()
                ->with(['product.category'])
                ->find($variantId);

            if (! $variant instanceof ProductVariant || ! $variant->isAvailableForSale(1)) {
                throw ValidationException::withMessages([
                    'product_variant_id' => 'Esta variação não está mais disponível para venda.',
                ]);
            }

            if (! $variant->hasStock($quantity)) {
                throw ValidationException::withMessages([
                    'quantity' => "Estoque insuficiente. Disponível: {$variant->stock_quantity} unidade(s).",
                ]);
            }

            $unitPrice = $variant->effective_price;
            if ($unitPrice === null) {
                throw ValidationException::withMessages([
                    'product_variant_id' => 'Preço da variação indisponível.',
                ]);
            }

            $rawItems[$variantId] = [
                'variant_id' => $variantId,
                'quantity' => $quantity,
                'added_unit_price_cents' => self::decimalToCents($unitPrice),
            ];

            $this->writeRawSessionItems($rawItems);

            return $this->buildSummary($rawItems);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function remove(int $variantId): array
    {
        return $this->withSessionLock(function () use ($variantId): array {
            $rawItems = $this->readRawSessionItems();
            unset($rawItems[$variantId]);

            $this->writeRawSessionItems($rawItems);

            return $this->buildSummary($rawItems);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function clear(): array
    {
        return $this->withSessionLock(function (): array {
            $this->sessionManager->driver()->forget(self::SESSION_KEY);

            return $this->buildSummary([]);
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function items(): array
    {
        return $this->summary()['items'];
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return $this->buildSummary($this->readRawSessionItems());
    }

    /**
     * Retorna os itens brutos da sessão com o preço observado na adição,
     * para revalidação transacional no OrderService / Checkout.
     *
     * @return array<int, array{variant_id: int, quantity: int, expected_unit_price_cents: int|null}>
     */
    public function checkoutItemsPayload(): array
    {
        $items = [];

        foreach ($this->readRawSessionItems() as $variantId => $entry) {
            $items[] = [
                'variant_id' => $variantId,
                'quantity' => $entry['quantity'],
                'expected_unit_price_cents' => $entry['added_unit_price_cents'],
            ];
        }

        return $items;
    }

    /**
     * Confirma explicitamente os preços atuais do catálogo para os itens do carrinho.
     *
     * @return array<string, mixed>
     */
    public function acknowledgeCurrentPrices(): array
    {
        return $this->withSessionLock(function (): array {
            $rawItems = $this->readRawSessionItems();

            if ($rawItems === []) {
                return $this->buildSummary([]);
            }

            $variants = ProductVariant::query()
                ->with(['product'])
                ->whereIn('id', array_keys($rawItems))
                ->get()
                ->keyBy('id');

            foreach ($rawItems as $variantId => &$entry) {
                $variant = $variants->get($variantId);
                if ($variant instanceof ProductVariant && $variant->effective_price !== null) {
                    $entry['added_unit_price_cents'] = self::decimalToCents($variant->effective_price);
                }
            }
            unset($entry);

            $this->writeRawSessionItems($rawItems);

            return $this->buildSummary($rawItems);
        });
    }

    /**
     * Executa uma operação protegida pelo lock de sessão do carrinho (integração com checkout).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runWithinCartLock(callable $callback): mixed
    {
        return $this->withSessionLock($callback);
    }

    /**
     * Gera um hash determinístico SHA-256 do resumo atual de itens e preços do carrinho,
     * usado para vincular a confirmação explícita de valores no checkout.
     *
     * @param  array<string, mixed>|null  $summary
     */
    public function computePriceSnapshotHash(?array $summary = null): string
    {
        $resolved = $summary ?? $this->summary();
        $canonicalItems = [];

        foreach ($resolved['items'] ?? [] as $item) {
            if (! ($item['is_available'] ?? false)) {
                continue;
            }

            $canonicalItems[(int) $item['variant_id']] = [
                'variant_id' => (int) $item['variant_id'],
                'quantity' => (int) $item['quantity'],
                'unit_price_cents' => (int) $item['unit_price_cents'],
            ];
        }

        ksort($canonicalItems, SORT_NUMERIC);

        $payload = [
            'items' => array_values($canonicalItems),
            'subtotal_cents' => (int) ($resolved['subtotal_cents'] ?? 0),
            'shipping_cents' => (int) ($resolved['shipping_cents'] ?? 0),
            'total_cents' => (int) ($resolved['total_cents'] ?? 0),
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * Limpa o carrinho somente se os itens/quantidades/preços atuais na sessão ainda corresponderem
     * ao snapshot confirmado antes da reserva de estoque (mesmo que o estoque tenha zerado na criação
     * do próprio pedido), impedindo apagar itens adicionados em uma compra posterior.
     */
    public function clearIfMatchesSnapshot(string $expectedSnapshotHash): void
    {
        $this->withSessionLock(function () use ($expectedSnapshotHash): void {
            $rawItems = $this->readRawSessionItems();

            if ($rawItems === []) {
                return;
            }

            $currentHash = $this->computeSessionItemsSnapshotHash($rawItems);

            if (hash_equals($expectedSnapshotHash, $currentHash)) {
                $this->sessionManager->driver()->forget(self::SESSION_KEY);
            }
        });
    }

    /**
     * Calcula o hash canônico dos itens atualmente na sessão independentemente da baixa de estoque
     * recém-efetuada pelo próprio pedido.
     *
     * @param  array<int, array{quantity: int, added_unit_price_cents: int|null}>  $rawItems
     */
    private function computeSessionItemsSnapshotHash(array $rawItems): string
    {
        $variants = ProductVariant::withTrashed()
            ->with([
                'product' => fn (BelongsTo $query) => $query->withTrashed()->with([
                    'category' => fn (BelongsTo $categoryQuery) => $categoryQuery->withTrashed(),
                ]),
            ])
            ->whereIn('id', array_keys($rawItems))
            ->get()
            ->keyBy('id');

        $canonicalItems = [];
        $subtotalCents = 0;

        foreach ($rawItems as $variantId => $entry) {
            $quantity = max(1, (int) $entry['quantity']);
            $variant = $variants->get($variantId);

            if (! $variant instanceof ProductVariant || $variant->product === null || $variant->product->category === null) {
                continue;
            }

            $product = $variant->product;
            $category = $product->category;

            $commerciallyActive = $variant->is_active
                && ! $variant->trashed()
                && $product->is_active
                && ! $product->trashed()
                && $category->is_active
                && ! $category->trashed();

            if (! $commerciallyActive) {
                continue;
            }

            $unitPriceCents = self::decimalToCents($variant->effective_price ?? '0.00');
            if (
                $unitPriceCents > OrderService::MAX_DECIMAL_10_2_CENTS
                || $unitPriceCents > intdiv(OrderService::MAX_DECIMAL_10_2_CENTS, $quantity)
                || $subtotalCents > (OrderService::MAX_DECIMAL_10_2_CENTS - ($unitPriceCents * $quantity))
            ) {
                continue;
            }

            $canonicalItems[(int) $variantId] = [
                'variant_id' => (int) $variantId,
                'quantity' => $quantity,
                'unit_price_cents' => $unitPriceCents,
            ];
            $subtotalCents += $unitPriceCents * $quantity;
        }

        ksort($canonicalItems, SORT_NUMERIC);

        $payload = [
            'items' => array_values($canonicalItems),
            'subtotal_cents' => $subtotalCents,
            'shipping_cents' => 0,
            'total_cents' => $subtotalCents,
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public static function decimalToCents(string $amount): int
    {
        $normalized = trim($amount);

        if (preg_match('/^\d+(?:\.\d+)?$/', $normalized) !== 1) {
            throw new InvalidArgumentException("Valor monetário inválido: {$amount}");
        }

        [$integerPart, $decimalPart] = array_pad(explode('.', $normalized, 2), 2, '00');
        $paddedDecimal = substr(str_pad($decimalPart, 2, '0', STR_PAD_RIGHT), 0, 2);

        return ((int) $integerPart * 100) + (int) $paddedDecimal;
    }

    public static function centsToDecimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }

    /**
     * @param  array<int, array{variant_id: int, quantity: int, added_unit_price_cents: int|null}>  $rawItems
     * @return array<string, mixed>
     */
    private function buildSummary(array $rawItems): array
    {
        if ($rawItems === []) {
            return [
                'items' => [],
                'items_count' => 0,
                'distinct_items_count' => 0,
                'subtotal_cents' => 0,
                'subtotal_amount' => '0.00',
                'shipping_cents' => 0,
                'shipping_amount' => '0.00',
                'total_cents' => 0,
                'total_amount' => '0.00',
                'warnings' => [],
                'has_issues' => false,
                'has_blocking_issues' => false,
                'can_checkout' => false,
            ];
        }

        $variants = ProductVariant::withTrashed()
            ->with([
                'product' => fn (BelongsTo $query) => $query->withTrashed()->with([
                    'category' => fn (BelongsTo $categoryQuery) => $categoryQuery->withTrashed(),
                    'primaryImage',
                ]),
            ])
            ->whereIn('id', array_keys($rawItems))
            ->get()
            ->keyBy('id');

        $items = [];
        $warnings = [];
        $itemsCount = 0;
        $subtotalCents = 0;
        $hasIssues = false;
        $hasBlockingIssues = false;

        foreach ($rawItems as $variantId => $entry) {
            $quantity = max(1, (int) $entry['quantity']);
            $addedPriceCents = $entry['added_unit_price_cents'];
            $variant = $variants->get($variantId);

            if (! $variant instanceof ProductVariant || $variant->product === null || $variant->product->category === null) {
                $hasIssues = true;
                $hasBlockingIssues = true;
                $message = "Um item do carrinho (variação #{$variantId}) não está mais disponível no catálogo.";
                $warnings[] = $message;

                $items[] = [
                    'variant_id' => $variantId,
                    'product_id' => null,
                    'product_name' => "Item indisponível (#{$variantId})",
                    'product_slug' => null,
                    'variant_label' => 'Indisponível',
                    'sku' => '',
                    'image_path' => null,
                    'quantity' => $quantity,
                    'stock_quantity' => 0,
                    'unit_price_cents' => 0,
                    'unit_price' => '0.00',
                    'previous_unit_price' => $addedPriceCents !== null ? self::centsToDecimal($addedPriceCents) : null,
                    'price_changed' => false,
                    'line_total_cents' => 0,
                    'line_total' => '0.00',
                    'status' => 'unavailable',
                    'is_available' => false,
                    'issue_message' => $message,
                ];

                continue;
            }

            $product = $variant->product;
            $category = $product->category;
            $currentPriceString = $variant->effective_price ?? '0.00';
            $unitPriceCents = self::decimalToCents($currentPriceString);
            $priceChanged = $addedPriceCents !== null && $unitPriceCents !== $addedPriceCents;
            $previousUnitPrice = $addedPriceCents !== null ? self::centsToDecimal($addedPriceCents) : null;

            $commerciallyActive = $variant->is_active
                && ! $variant->trashed()
                && $product->is_active
                && ! $product->trashed()
                && $category->is_active
                && ! $category->trashed();

            $status = 'available';
            $isAvailable = true;
            $issueMessage = null;
            $lineTotalCents = 0;

            if (! $commerciallyActive) {
                $status = 'unavailable';
                $isAvailable = false;
                $hasIssues = true;
                $hasBlockingIssues = true;
                $issueMessage = "\"{$product->name} ({$variant->label})\" não está mais disponível para venda. Remova-o do carrinho.";
                $warnings[] = $issueMessage;
            } elseif ($variant->stock_quantity <= 0) {
                $status = 'out_of_stock';
                $isAvailable = false;
                $hasIssues = true;
                $hasBlockingIssues = true;
                $issueMessage = "\"{$product->name} ({$variant->label})\" está esgotado no momento.";
                $warnings[] = $issueMessage;
            } elseif ($variant->stock_quantity < $quantity) {
                $status = 'insufficient_stock';
                $isAvailable = false;
                $hasIssues = true;
                $hasBlockingIssues = true;
                $issueMessage = "Estoque insuficiente para \"{$product->name} ({$variant->label})\": disponível {$variant->stock_quantity}, no carrinho {$quantity}.";
                $warnings[] = $issueMessage;
                $lineTotalCents = $unitPriceCents * $quantity;
            } else {
                if (
                    $unitPriceCents > OrderService::MAX_DECIMAL_10_2_CENTS
                    || $unitPriceCents > intdiv(OrderService::MAX_DECIMAL_10_2_CENTS, $quantity)
                    || $subtotalCents > (OrderService::MAX_DECIMAL_10_2_CENTS - ($unitPriceCents * $quantity))
                ) {
                    $status = 'limit_exceeded';
                    $isAvailable = false;
                    $hasIssues = true;
                    $hasBlockingIssues = true;
                    $issueMessage = "O subtotal de \"{$product->name} ({$variant->label})\" excede o limite monetário permitido.";
                    $warnings[] = $issueMessage;
                } else {
                    $lineTotalCents = $unitPriceCents * $quantity;
                    $subtotalCents += $lineTotalCents;
                    $itemsCount += $quantity;
                }
            }

            if ($priceChanged) {
                $hasIssues = true;
                $warnings[] = "O preço de \"{$product->name} ({$variant->label})\" mudou de R$ {$previousUnitPrice} para R$ {$currentPriceString}.";
            }

            $items[] = [
                'variant_id' => $variant->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_slug' => $product->slug,
                'variant_label' => $variant->label,
                'sku' => $variant->sku,
                'image_path' => $product->primaryImage?->path,
                'quantity' => $quantity,
                'stock_quantity' => $variant->stock_quantity,
                'unit_price_cents' => $unitPriceCents,
                'unit_price' => self::centsToDecimal($unitPriceCents),
                'previous_unit_price' => $previousUnitPrice,
                'price_changed' => $priceChanged,
                'line_total_cents' => $lineTotalCents,
                'line_total' => self::centsToDecimal($lineTotalCents),
                'status' => $status,
                'is_available' => $isAvailable,
                'issue_message' => $issueMessage,
            ];
        }

        $shippingCents = 0;
        $totalCents = $subtotalCents + $shippingCents;
        $hasEnabledCheckoutChannel = (bool) config('store.checkout.whatsapp_enabled', true)
            || (bool) config('store.checkout.mercado_pago_enabled', false);

        return [
            'items' => $items,
            'items_count' => $itemsCount,
            'distinct_items_count' => count($items),
            'subtotal_cents' => $subtotalCents,
            'subtotal_amount' => self::centsToDecimal($subtotalCents),
            'shipping_cents' => $shippingCents,
            'shipping_amount' => self::centsToDecimal($shippingCents),
            'total_cents' => $totalCents,
            'total_amount' => self::centsToDecimal($totalCents),
            'warnings' => $warnings,
            'has_issues' => $hasIssues,
            'has_blocking_issues' => $hasBlockingIssues,
            'can_checkout' => $itemsCount > 0 && ! $hasBlockingIssues && $hasEnabledCheckoutChannel,
        ];
    }

    /**
     * @return array<int, array{variant_id: int, quantity: int, added_unit_price_cents: int|null}>
     */
    private function readRawSessionItems(): array
    {
        $stored = $this->sessionManager->driver()->get(self::SESSION_KEY, []);

        if (! is_array($stored)) {
            return [];
        }

        $normalized = [];

        foreach ($stored as $key => $entry) {
            if (is_array($entry)) {
                $variantId = (int) ($entry['variant_id'] ?? $key);
                $quantity = (int) ($entry['quantity'] ?? 0);
                $addedCents = isset($entry['added_unit_price_cents']) && is_int($entry['added_unit_price_cents'])
                    ? $entry['added_unit_price_cents']
                    : null;
            } else {
                $variantId = (int) $key;
                $quantity = (int) $entry;
                $addedCents = null;
            }

            if ($variantId > 0 && $quantity > 0) {
                $normalized[$variantId] = [
                    'variant_id' => $variantId,
                    'quantity' => $quantity,
                    'added_unit_price_cents' => $addedCents,
                ];
            }
        }

        return $normalized;
    }

    /**
     * @param  array<int, array{variant_id: int, quantity: int, added_unit_price_cents: int|null}>  $items
     */
    private function writeRawSessionItems(array $items): void
    {
        $session = $this->sessionManager->driver();

        if ($items === []) {
            $session->forget(self::SESSION_KEY);

            return;
        }

        $session->put(self::SESSION_KEY, $items);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withSessionLock(callable $callback): mixed
    {
        $sessionId = $this->sessionManager->driver()->getId() ?: 'default';
        $lockKey = "cart:session:{$sessionId}";

        if (isset($this->heldSessionLocks[$lockKey])) {
            return $callback();
        }

        try {
            return Cache::lock($lockKey, 10)->block(10, function () use ($lockKey, $callback): mixed {
                $this->heldSessionLocks[$lockKey] = true;

                try {
                    return $callback();
                } finally {
                    unset($this->heldSessionLocks[$lockKey]);
                }
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'cart' => 'Não foi possível processar a atualização do carrinho. Tente novamente.',
            ]);
        }
    }
}
