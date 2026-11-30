<?php

namespace App\View\Composers;

use App\Models\Category;
use App\Models\StoreSetting;
use App\Services\CartService;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class StorefrontLayoutComposer
{
    public const CATEGORIES_CACHE_KEY = 'storefront.active_categories';

    public const SETTINGS_CACHE_KEY = 'storefront.store_settings_row';

    private const CATEGORIES_LOCK_KEY = 'storefront.lock.active_categories';

    private const SETTINGS_LOCK_KEY = 'storefront.lock.store_settings_row';

    private const CACHE_TTL_SECONDS = 300;

    private ?int $memoizedRequestId = null;

    private ?StoreSetting $memoizedSettings = null;

    /** @var Collection<int, Category>|null */
    private ?Collection $memoizedCategories = null;

    /** @var array<string, mixed>|null */
    private ?array $memoizedCartSummary = null;

    private bool $whatsappResolved = false;

    private ?string $memoizedWhatsappUrl = null;

    public function __construct(
        private readonly CartService $cartService,
    ) {}

    public function flushMemoized(): void
    {
        $this->memoizedSettings = null;
        $this->memoizedCategories = null;
        $this->memoizedCartSummary = null;
        $this->whatsappResolved = false;
        $this->memoizedWhatsappUrl = null;
    }

    private function syncRequestScope(): void
    {
        $currentRequestId = app()->bound('request') ? spl_object_id(request()) : null;

        if ($this->memoizedRequestId !== $currentRequestId) {
            $this->memoizedRequestId = $currentRequestId;
            $this->flushMemoized();
        }
    }

    public function compose(View $view): void
    {
        $this->syncRequestScope();
        $data = $view->getData();
        $isMinimalLayout = in_array($view->name(), [
            'layouts.checkout',
            'layouts.auth',
            'checkout.index',
            'orders.guest-show',
        ], true);

        if (isset($data['storeSettings']) && $data['storeSettings'] instanceof StoreSetting) {
            $this->memoizedSettings = $data['storeSettings'];
            $storeSettings = $data['storeSettings'];
        } else {
            $storeSettings = $this->resolveStoreSettings();
            $view->with('storeSettings', $storeSettings);
        }

        if (array_key_exists('whatsappConciergeUrl', $data)) {
            $this->whatsappResolved = true;
            $this->memoizedWhatsappUrl = is_string($data['whatsappConciergeUrl']) ? $data['whatsappConciergeUrl'] : null;
        } else {
            if (! $this->whatsappResolved) {
                $this->memoizedWhatsappUrl = $this->buildConciergeWhatsappUrl($storeSettings);
                $this->whatsappResolved = true;
            }
            $view->with('whatsappConciergeUrl', $this->memoizedWhatsappUrl);
        }

        if (! array_key_exists('mercadoPagoEnabled', $data)) {
            $view->with('mercadoPagoEnabled', (bool) config('store.checkout.mercado_pago_enabled', false));
        }

        if ($isMinimalLayout) {
            return;
        }

        if (isset($data['categories']) && $data['categories'] instanceof Collection) {
            $this->memoizedCategories = $data['categories'];
        } else {
            $view->with('categories', $this->resolveCategories());
        }

        if (isset($data['cartSummary']) && is_array($data['cartSummary'])) {
            $this->memoizedCartSummary = $this->enrichCartSummaryImages($data['cartSummary']);
        } elseif ($this->memoizedCartSummary === null) {
            $this->memoizedCartSummary = $this->enrichCartSummaryImages($this->cartService->summary());
        }

        $view->with('cartSummary', $this->memoizedCartSummary);
    }

    public static function invalidateSettingsCacheAfterCommit(): void
    {
        DB::afterCommit(static function (): void {
            self::runWithCacheLock(self::SETTINGS_LOCK_KEY, static function (): void {
                Cache::forget(self::SETTINGS_CACHE_KEY);
            });

            if (app()->resolved(self::class)) {
                app(self::class)->flushMemoized();
            }
        });
    }

    public static function invalidateCategoriesCacheAfterCommit(): void
    {
        DB::afterCommit(static function (): void {
            self::runWithCacheLock(self::CATEGORIES_LOCK_KEY, static function (): void {
                Cache::forget(self::CATEGORIES_CACHE_KEY);
            });

            if (app()->resolved(self::class)) {
                app(self::class)->flushMemoized();
            }
        });
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private static function runWithCacheLock(string $lockKey, callable $callback): mixed
    {
        $store = Cache::getStore();

        if ($store instanceof LockProvider) {
            return Cache::lock($lockKey, 5)->block(3, $callback);
        }

        return $callback();
    }

    public function resolveStoreSettings(): StoreSetting
    {
        $this->syncRequestScope();

        if ($this->memoizedSettings instanceof StoreSetting) {
            return $this->memoizedSettings;
        }

        $cached = Cache::get(self::SETTINGS_CACHE_KEY);

        if ($cached === null) {
            $cached = self::runWithCacheLock(self::SETTINGS_LOCK_KEY, static function (): array|string {
                $rechecked = Cache::get(self::SETTINGS_CACHE_KEY);
                if (is_array($rechecked) || $rechecked === '__empty__') {
                    return $rechecked;
                }

                $row = StoreSetting::query()
                    ->useWritePdo()
                    ->orderBy('id')
                    ->first(['id', 'whatsapp_number', 'free_shipping_label', 'business_details', 'audience_mode', 'audience_approved_at']);

                $payload = $row === null
                    ? '__empty__'
                    : [
                        'id' => (int) $row->id,
                        'whatsapp_number' => (string) $row->whatsapp_number,
                        'free_shipping_label' => (string) $row->free_shipping_label,
                        'business_details' => $row->business_details,
                        'audience_mode' => $row->audience_mode,
                        'audience_approved_at' => $row->getRawOriginal('audience_approved_at'),
                    ];

                Cache::put(self::SETTINGS_CACHE_KEY, $payload, self::CACHE_TTL_SECONDS);

                return $payload;
            });
        }

        if (is_array($cached) && isset($cached['id'])) {
            $model = (new StoreSetting)->forceFill([
                'id' => (int) $cached['id'],
                'whatsapp_number' => (string) ($cached['whatsapp_number'] ?? ''),
                'free_shipping_label' => (string) ($cached['free_shipping_label'] ?? ''),
                'business_details' => $cached['business_details'] ?? null,
                'audience_mode' => $cached['audience_mode'] ?? 'off',
                'audience_approved_at' => $cached['audience_approved_at'] ?? null,
            ]);
            $model->exists = true;

            return $this->memoizedSettings = $model;
        }

        return $this->memoizedSettings = new StoreSetting([
            'whatsapp_number' => (string) config('store.whatsapp_number', ''),
            'free_shipping_label' => (string) config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil'),
        ]);
    }

    /**
     * @return Collection<int, Category>
     */
    public function resolveCategories(): Collection
    {
        $this->syncRequestScope();

        if ($this->memoizedCategories instanceof Collection) {
            return $this->memoizedCategories;
        }

        $cachedRows = Cache::get(self::CATEGORIES_CACHE_KEY);

        if (! is_array($cachedRows)) {
            $cachedRows = self::runWithCacheLock(self::CATEGORIES_LOCK_KEY, static function (): array {
                $rechecked = Cache::get(self::CATEGORIES_CACHE_KEY);
                if (is_array($rechecked)) {
                    return $rechecked;
                }

                $rows = Category::query()
                    ->useWritePdo()
                    ->active()
                    ->ordered()
                    ->orderBy('id')
                    ->get(['id', 'name', 'slug', 'description', 'sort_order', 'is_active'])
                    ->map(static fn (Category $category): array => [
                        'id' => (int) $category->id,
                        'name' => (string) $category->name,
                        'slug' => (string) $category->slug,
                        'description' => $category->description !== null ? (string) $category->description : null,
                        'sort_order' => (int) $category->sort_order,
                        'is_active' => (bool) $category->is_active,
                    ])
                    ->all();

                Cache::put(self::CATEGORIES_CACHE_KEY, $rows, self::CACHE_TTL_SECONDS);

                return $rows;
            });
        }

        return $this->memoizedCategories = Category::hydrate($cachedRows);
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
            if (! is_array($item) || array_key_exists('image_url', $item)) {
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
