<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Policies\CategoryPolicy;
use App\Policies\OrderPolicy;
use App\Policies\ProductImagePolicy;
use App\Policies\ProductPolicy;
use App\Policies\ProductVariantPolicy;
use App\Policies\StoreSettingPolicy;
use App\View\Composers\StorefrontLayoutComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Comandos de console que destroem ou revertem dados/schema.
     *
     * @var array<int, string>
     */
    private const DESTRUCTIVE_COMMANDS = [
        'migrate:fresh',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
        'db:wipe',
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(StorefrontLayoutComposer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(ProductVariant::class, ProductVariantPolicy::class);
        Gate::policy(ProductImage::class, ProductImagePolicy::class);
        Gate::policy(StoreSetting::class, StoreSettingPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);

        $forgetCategoriesCache = function (): void {
            Cache::forget(StorefrontLayoutComposer::CATEGORIES_CACHE_KEY);
            if ($this->app->resolved(StorefrontLayoutComposer::class)) {
                $this->app->make(StorefrontLayoutComposer::class)->flushMemoized();
            }
        };
        Category::saved($forgetCategoriesCache);
        Category::deleted($forgetCategoriesCache);
        Category::restored($forgetCategoriesCache);

        $forgetSettingsCache = function (): void {
            Cache::forget(StorefrontLayoutComposer::SETTINGS_CACHE_KEY);
            if ($this->app->resolved(StorefrontLayoutComposer::class)) {
                $this->app->make(StorefrontLayoutComposer::class)->flushMemoized();
            }
        };
        StoreSetting::saved($forgetSettingsCache);
        StoreSetting::deleted($forgetSettingsCache);

        View::composer([
            'layouts.app',
            'layouts.checkout',
            'layouts.auth',
            'cart.index',
            'checkout.index',
            'orders.guest-show',
            'account.orders.index',
            'account.orders.show',
        ], StorefrontLayoutComposer::class);

        Password::defaults(fn (): Password => Password::min(8)->letters()->numbers());

        RateLimiter::for('auth-login', fn (Request $request): Limit => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('auth-register', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('auth-password-reset', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('cart-mutations', fn (Request $request): Limit => Limit::perMinute(60)->by((string) ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('checkout-page', fn (Request $request): Limit => Limit::perMinute(30)->by((string) ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('checkout-submissions', function (Request $request): array {
            $actorKey = $request->user()?->id !== null
                ? 'user:'.$request->user()->id
                : 'session:'.($request->hasSession() ? $request->session()->getId() : $request->ip());

            return [
                Limit::perMinute(8)->by('checkout-actor:'.$actorKey),
                Limit::perMinute(15)->by('checkout-ip:'.$request->ip()),
            ];
        });
        RateLimiter::for('guest-order-lookup', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));

        DB::prohibitDestructiveCommands($this->app->environment('production'));

        if ($this->app->runningInConsole()) {
            Event::listen(CommandStarting::class, function (CommandStarting $event): void {
                if (! in_array($event->command, self::DESTRUCTIVE_COMMANDS, true)) {
                    return;
                }

                $connection = config('database.default');

                if ($event->input->hasOption('database') && $event->input->getOption('database')) {
                    $connection = (string) $event->input->getOption('database');
                }

                $database = (string) config("database.connections.{$connection}.database");
                $protectedDatabases = config('store.protected_databases', ['apratas925']);
                $testingDatabase = (string) config('store.testing_database', 'apratas925_testing');

                if (in_array($database, $protectedDatabases, true)) {
                    throw new RuntimeException(
                        "Comando destrutivo [{$event->command}] bloqueado no banco protegido [{$database}]."
                    );
                }

                if ($this->app->environment('testing') && $database !== $testingDatabase) {
                    throw new RuntimeException(
                        "Comando destrutivo [{$event->command}] em ambiente testing é permitido apenas em [{$testingDatabase}], recebido [{$database}]."
                    );
                }
            });
        }
    }
}
