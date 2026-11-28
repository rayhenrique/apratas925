<?php

namespace App\Services\Admin;

use App\Exceptions\Admin\InventoryException;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class InventoryService
{
    public const MAX_STOCK_QUANTITY = 1_000_000;

    /**
     * Ajusta `stock_quantity` de forma transacional por delta explícito (+/-),
     * utilizando a mesma ordem global de locks do `OrderService` (`ProductVariant FOR UPDATE` -> `Product FOR SHARE`)
     * sem alterar reservas existentes nem sobrescrever saldos concorrentes.
     */
    public function adjustStock(ProductVariant|int $variant, int $delta): ProductVariant
    {
        if ($delta === 0) {
            throw new InventoryException('O ajuste de estoque deve ser diferente de zero.');
        }

        $variantId = $variant instanceof ProductVariant ? $variant->id : $variant;

        return DB::transaction(function () use ($variantId, $delta): ProductVariant {
            $lockedVariant = ProductVariant::withTrashed()
                ->whereKey($variantId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedVariant->trashed()) {
                throw new InventoryException('Não é permitido ajustar estoque de uma variação excluída. Restaure a variação primeiro.');
            }

            $product = Product::withTrashed()
                ->whereKey($lockedVariant->product_id)
                ->sharedLock()
                ->first();

            if (! $product instanceof Product || $product->trashed()) {
                throw new InventoryException('Não é permitido ajustar estoque de variação cujo produto foi excluído.');
            }

            $newStock = $lockedVariant->stock_quantity + $delta;

            if ($newStock < 0) {
                throw new InventoryException(
                    "Estoque insuficiente para redução solicitada. Saldo disponível atual: {$lockedVariant->stock_quantity}."
                );
            }

            if ($newStock > self::MAX_STOCK_QUANTITY) {
                throw new InventoryException(
                    'O saldo de estoque resultante excede o limite máximo permitido ('.self::MAX_STOCK_QUANTITY.').'
                );
            }

            ProductVariant::withTrashed()
                ->whereKey($lockedVariant->id)
                ->update([
                    'stock_quantity' => $newStock,
                    'updated_at' => now(),
                ]);

            /** @var ProductVariant $fresh */
            $fresh = ProductVariant::query()->with('product')->findOrFail($lockedVariant->id);

            return $fresh;
        }, attempts: 3);
    }

    public function incrementStock(ProductVariant|int $variant, int $quantity): ProductVariant
    {
        if ($quantity <= 0) {
            throw new InventoryException('A quantidade para entrada de estoque deve ser maior que zero.');
        }

        return $this->adjustStock($variant, $quantity);
    }

    public function decrementStock(ProductVariant|int $variant, int $quantity): ProductVariant
    {
        if ($quantity <= 0) {
            throw new InventoryException('A quantidade para saída de estoque deve ser maior que zero.');
        }

        return $this->adjustStock($variant, -$quantity);
    }
}
