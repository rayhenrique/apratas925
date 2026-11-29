<?php

namespace App\View\Composers;

use App\Models\Category;
use App\Models\StoreSetting;
use App\Services\CartService;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class StorefrontLayoutComposer
{
    public function __construct(
        private readonly CartService $cartService,
    ) {}

    public function compose(View $view): void
    {
        $data = $view->getData();
        $isMinimalLayout = in_array($view->name(), [
            'layouts.checkout',
            'layouts.auth',
            'checkout.index',
            'orders.guest-show',
        ], true);

        $storeSettings = $data['storeSettings'] ?? null;
        if (! $storeSettings instanceof StoreSetting) {
            $storeSettings = StoreSetting::query()->orderBy('id')->first() ?? new StoreSetting([
                'whatsapp_number' => (string) config('store.whatsapp_number', ''),
                'free_shipping_label' => (string) config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil'),
            ]);
            $view->with('storeSettings', $storeSettings);
        }

        if (! array_key_exists('whatsappConciergeUrl', $data)) {
            $view->with('whatsappConciergeUrl', $this->buildConciergeWhatsappUrl($storeSettings));
        }

        if (! array_key_exists('mercadoPagoEnabled', $data)) {
            $view->with('mercadoPagoEnabled', (bool) config('store.checkout.mercado_pago_enabled', false));
        }

        if ($isMinimalLayout) {
            return;
        }

        $isTransactionalAppView = in_array($view->name(), [
            'cart.index',
            'account.orders.index',
            'account.orders.show',
        ], true);

        if (! array_key_exists('categories', $data)) {
            $view->with(
                'categories',
                $isTransactionalAppView
                    ? collect()
                    : Category::query()->active()->ordered()->orderBy('id')->get()
            );
        }

        $cartSummary = $data['cartSummary'] ?? null;
        if (! is_array($cartSummary)) {
            $cartSummary = $this->cartService->summary();
        }

        $view->with('cartSummary', $this->enrichCartSummaryImages($cartSummary));
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function enrichCartSummaryImages(array $summary): array
    {
        $items = $summary['items'] ?? null;
        if (! is_array($items) || $items === []) {
            return $summary;
        }

        $disk = (string) config('store.images.disk', 'public');
        $storage = Storage::disk($disk);

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            if (array_key_exists('image_url', $item)) {
                continue;
            }

            $rawPath = is_string($item['image_path'] ?? null) ? trim($item['image_path']) : '';
            $items[$index]['image_url'] = ($rawPath !== '' && ! str_contains($rawPath, '..'))
                ? $storage->url($rawPath)
                : null;
        }

        $summary['items'] = $items;

        return $summary;
    }

    private function buildConciergeWhatsappUrl(StoreSetting $storeSettings): ?string
    {
        if (! (bool) config('store.checkout.whatsapp_enabled', true)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $storeSettings->whatsapp_number) ?? '';

        if (preg_match('/^[1-9]\d{11,14}$/', $digits) !== 1) {
            return null;
        }

        if (app()->environment('production') && StoreSettingSeeder::isPlaceholderWhatsapp($digits)) {
            return null;
        }

        $message = 'Olá! Gostaria de ajuda com meu atendimento na A. Pratas 925.';

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}
