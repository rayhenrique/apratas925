<?php

namespace App\Services\Admin;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AdminDashboardService
{
    /**
     * Calcula indicadores reais de catálogo, estoque baixo, pedidos por status e vendas confirmadas.
     *
     * @return array{
     *     products: array{total: int, active: int, inactive: int, featured: int, trashed: int},
     *     variants: array{total: int, low_stock_count: int, out_of_stock_count: int, low_stock_threshold: int},
     *     low_stock_variants: Collection<int, ProductVariant>,
     *     orders_by_status: array<string, int>,
     *     confirmed_sales: array{orders_count: int, total_revenue: string},
     *     recent_orders: Collection<int, Order>,
     * }
     */
    public function metrics(): array
    {
        $lowStockThreshold = max(1, (int) config('store.admin.low_stock_threshold', 3));

        $productAgg = Product::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count')
            ->selectRaw('SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive_count')
            ->selectRaw('SUM(CASE WHEN is_featured = 1 THEN 1 ELSE 0 END) as featured_count')
            ->first();

        $trashedProductsCount = Product::onlyTrashed()->count();

        $variantAgg = ProductVariant::query()
            ->whereHas('product')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN stock_quantity <= ? THEN 1 ELSE 0 END) as low_stock_count', [$lowStockThreshold])
            ->selectRaw('SUM(CASE WHEN stock_quantity = 0 THEN 1 ELSE 0 END) as out_of_stock_count')
            ->first();

        $lowStockVariants = ProductVariant::query()
            ->with(['product.category'])
            ->whereHas('product')
            ->where('stock_quantity', '<=', $lowStockThreshold)
            ->orderBy('stock_quantity')
            ->orderBy('id')
            ->limit(10)
            ->get();

        $rawStatusCounts = Order::query()
            ->select('status', DB::raw('COUNT(*) as aggregate_count'))
            ->groupBy('status')
            ->pluck('aggregate_count', 'status')
            ->all();

        $ordersByStatus = [];
        foreach (OrderStatus::cases() as $status) {
            $ordersByStatus[$status->value] = (int) ($rawStatusCounts[$status->value] ?? 0);
        }

        $confirmedStatuses = [
            OrderStatus::Paid->value,
            OrderStatus::Shipped->value,
            OrderStatus::Delivered->value,
        ];

        $confirmedAgg = Order::query()
            ->whereIn('status', $confirmedStatuses)
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_revenue')
            ->first();

        $totalRevenueRaw = (string) ($confirmedAgg?->total_revenue ?? '0.00');
        $totalRevenueNormalized = CartService::centsToDecimal(CartService::decimalToCents($totalRevenueRaw));

        $recentOrders = Order::query()
            ->withCount('items')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return [
            'products' => [
                'total' => (int) ($productAgg?->total ?? 0),
                'active' => (int) ($productAgg?->active_count ?? 0),
                'inactive' => (int) ($productAgg?->inactive_count ?? 0),
                'featured' => (int) ($productAgg?->featured_count ?? 0),
                'trashed' => $trashedProductsCount,
            ],
            'variants' => [
                'total' => (int) ($variantAgg?->total ?? 0),
                'low_stock_count' => (int) ($variantAgg?->low_stock_count ?? 0),
                'out_of_stock_count' => (int) ($variantAgg?->out_of_stock_count ?? 0),
                'low_stock_threshold' => $lowStockThreshold,
            ],
            'low_stock_variants' => $lowStockVariants,
            'orders_by_status' => $ordersByStatus,
            'confirmed_sales' => [
                'orders_count' => (int) ($confirmedAgg?->orders_count ?? 0),
                'total_revenue' => $totalRevenueNormalized,
            ],
            'recent_orders' => $recentOrders,
        ];
    }
}
