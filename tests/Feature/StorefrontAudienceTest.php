<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\Admin\StoreSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StorefrontAudienceTest extends TestCase
{
    use RefreshDatabase;

    private const DESKTOP = 'Mozilla/5.0 Chrome/120.0 Safari/537.36';

    public function test_only_eligible_public_navigation_is_counted_and_categories_and_products_use_catalog_ids(): void
    {
        $day = '2026-11-30';
        config(['app.timezone' => 'America/Fortaleza']);
        $this->travelTo(Carbon::parse($day.' 23:30', 'America/Fortaleza'));
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->for($category)->create(['is_active' => true]);
        $desktop = ['User-Agent' => self::DESKTOP, 'Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-Dest' => 'document', 'Sec-Fetch-User' => '?1'];
        $this->get('/', $desktop)->assertOk()->assertDontSee('name="storefront-audience"', false);
        $this->enableAudience();
        $this->get('/', $desktop)->assertOk();
        $this->assertDatabaseCount('audience_daily_totals', 0);

        $this->app['env'] = 'local';
        $this->get('/', $desktop)->assertOk()->assertSee('name="storefront-audience"', false);
        $this->get('/', $desktop)->assertOk();
        $this->get(route('products.index', ['categoria' => $category->slug, 'q' => 'pessoa@example.test']), [
            ...$desktop, 'User-Agent' => 'Mozilla/5.0 Android Mobile Chrome/120.0',
        ])->assertOk();
        $this->get(route('products.show', $product->slug), [
            ...$desktop, 'User-Agent' => 'Mozilla/5.0 iPad Safari/604.1',
        ])->assertOk();
        $this->get('/', $desktop + ['Sec-Purpose' => 'prefetch;prerender'])->assertOk();
        $this->get('/', [...$desktop, 'Sec-Fetch-Mode' => 'cors'])->assertOk();
        $this->get('/', [...$desktop, 'Sec-Fetch-User' => ''])->assertOk();
        $this->get('/', $desktop + ['Sec-GPC' => '1'])->assertOk();
        $this->get('/', [...$desktop, 'User-Agent' => self::DESKTOP.' Googlebot'])->assertOk();
        $this->head('/', $desktop)->assertOk();
        $this->get('/carrinho', $desktop)->assertOk();
        $this->get('/produtos/peca-inexistente', $desktop)->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())
            ->get('/', $desktop)->assertOk()->assertDontSee('name="storefront-audience"', false);

        $this->assertDatabaseHas('audience_daily_totals', ['day' => $day, 'metric' => 'page', 'dimension' => 'home', 'total' => 2]);
        $this->assertDatabaseHas('audience_daily_totals', ['day' => $day, 'metric' => 'category', 'dimension' => (string) $category->id, 'total' => 1]);
        $this->assertDatabaseHas('audience_daily_totals', ['day' => $day, 'metric' => 'product', 'dimension' => (string) $product->id, 'total' => 1]);
        foreach (['desktop' => 2, 'mobile' => 1, 'tablet' => 1] as $device => $total) {
            $this->assertDatabaseHas('audience_daily_totals', ['metric' => 'device', 'dimension' => $device, 'total' => $total]);
        }
        $this->assertDatabaseCount('audience_daily_totals', 9);
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('audience', fn (array $stats): bool => $stats['products'][0]['name'] === $product->name &&
                $stats['categories'][0]['name'] === $category->name &&
                $stats['devices'] === ['Mobile' => 1, 'Desktop' => 2, 'Tablet' => 1]);
    }

    public function test_period_estimate_merges_days_and_only_storefront_entrances_retain_domains(): void
    {
        config([
            'app.timezone' => 'America/Fortaleza',
            'app.key' => str_repeat('T', 32),
        ]);
        $this->enableAudience('estimated');
        $this->app['env'] = 'local';
        $day = Carbon::parse('2026-11-30 12:00', 'America/Fortaleza');
        $desktop = ['User-Agent' => self::DESKTOP, 'Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-User' => '?1'];
        $this->travelTo($day->copy()->subDay());
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->get('/', $desktop + ['Referer' => 'https://perfil.busca.com.br/consulta?email=fixture@example.test'])->assertOk();
        $this->travelTo($day);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])->get('/', $desktop)->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->get('/produtos', $desktop + ['Sec-Fetch-Site' => 'same-origin'])->assertOk();
        $this->get('/produtos', $desktop + ['Sec-Fetch-Site' => 'same-origin'])->assertOk();

        $this->assertDatabaseCount('audience_daily_totals', 10);
        $this->assertDatabaseHas('audience_daily_totals', ['metric' => 'visit', 'dimension' => 'busca.com.br', 'total' => 1]);
        $this->assertDatabaseHas('audience_daily_totals', ['metric' => 'visit', 'dimension' => 'direto', 'total' => 1]);
        $this->assertSame(3, DB::table('audience_daily_totals')->where('metric', 'unique')->count());

        Order::factory()->paid()->create(['created_at' => $day->copy()->subDays(10), 'paid_at' => $day]);
        Order::factory()->paid()->create(['created_at' => $day->copy()->subDay(), 'paid_at' => $day]);
        Order::factory()->create(['created_at' => $day, 'paid_at' => null]);
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.dashboard', ['periodo' => 7]))->assertOk()
            ->assertViewHas('audience', fn (array $stats): bool => $stats['uniqueToday'] === 2 &&
                $stats['uniqueYesterday'] === 1 && $stats['uniqueInPeriod'] === 2 &&
                $stats['visitsToday'] === 1 && $stats['visitsYesterday'] === 1 &&
                $stats['viewsInPeriod'] === 4 && $stats['orders'] === ['placed' => 2, 'paid' => 2, 'cohortPaid' => 1] &&
                $stats['ordersPerVisit'] == 100 && $stats['paidOrderRate'] == 50);
    }

    public function test_whatsapp_clicks_are_aggregate_and_exclude_non_public_browser_requests_and_admins(): void
    {
        $this->enableAudience();
        $this->app['env'] = 'local';
        $headers = [
            'User-Agent' => self::DESKTOP,
            'Sec-Fetch-Site' => 'same-origin',
            'Sec-Fetch-Dest' => 'empty',
            'X-CSRF-TOKEN' => 'fixture-token',
        ];
        $url = route('audience.whatsapp');
        $this->withSession(['_token' => 'fixture-token']);
        $this->post($url, [], $headers)->assertNoContent();
        $this->post($url, [], [...$headers, 'Sec-Fetch-Site' => 'cross-site'])->assertNoContent();
        $this->post($url, [], $headers + ['DNT' => '1'])->assertNoContent();
        $this->actingAs(User::factory()->admin()->create())->post($url, [], $headers)->assertNoContent();

        $this->assertDatabaseHas('audience_daily_totals', ['metric' => 'whatsapp', 'dimension' => 'storefront', 'total' => 1]);
        $this->assertDatabaseCount('audience_daily_totals', 1);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_dashboard_periods_keep_thirty_day_total_and_retention_removes_only_expired_days(): void
    {
        config(['app.timezone' => 'America/Fortaleza']);
        $this->enableAudience();
        $this->app['env'] = 'local';
        $today = Carbon::parse('2026-11-30 10:00', 'America/Fortaleza');
        $this->travelTo($today);
        foreach ([0 => 2, 1 => 3, 15 => 4, 89 => 5, 90 => 6] as $daysAgo => $total) {
            DB::table('audience_daily_totals')->insert([
                'day' => $today->copy()->subDays($daysAgo)->toDateString(),
                'metric' => 'page', 'dimension' => 'home', 'total' => $total,
            ]);
        }

        $url = route('admin.dashboard', ['periodo' => 7]);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->customer()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());

        $this->get($url)->assertOk()->assertSeeText('Audiência da loja')->assertSeeText('Consultar valores diários')
            ->assertViewHas('audience', fn (array $stats): bool => $stats['today'] === 2 && $stats['yesterday'] === 3 &&
                $stats['lastThirty'] === 9 && count($stats['series']) === 7 && array_sum(array_column($stats['series'], 'views')) === 5);
        $this->get(route('admin.dashboard', ['periodo' => 90]))->assertOk()
            ->assertViewHas('audience', fn (array $stats): bool => array_sum(array_column($stats['series'], 'views')) === 14);
        $this->getJson(route('admin.dashboard', ['periodo' => 365]))->assertUnprocessable();

        $this->artisan('audience:prune')->assertSuccessful();
        $this->assertDatabaseCount('audience_daily_totals', 4);
    }

    public function test_admin_controls_audience_independently_with_approval_and_immediate_effect(): void
    {
        $setting = StoreSetting::factory()->create();
        $url = route('admin.settings.audience.update');
        $this->assertSame('off', $setting->refresh()->audienceMode());
        $this->putJson($url, ['mode' => 'basic', 'approval' => '1'])->assertUnauthorized();
        $this->actingAs(User::factory()->customer()->create())
            ->putJson($url, ['mode' => 'estimated', 'approval' => '1'])->assertForbidden();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->putJson($url, ['mode' => 'basic'])->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->actingAs($admin)->putJson($url, ['mode' => 'not-a-mode', 'approval' => '1'])->assertUnprocessable()->assertJsonValidationErrors('mode');
        $this->assertSame('off', $setting->refresh()->audienceMode());
        $this->get(route('admin.settings.edit'))->assertOk()->assertSeeText('Salvar medição de audiência');

        $this->app['env'] = 'local';
        $headers = ['User-Agent' => self::DESKTOP];
        $customer = User::factory()->customer()->create();
        $this->actingAs($customer)->get('/', $headers)->assertOk()->assertDontSee('name="storefront-audience"', false);
        $token = ['X-CSRF-TOKEN' => 'fixture-token'];
        $this->actingAs($admin)->withSession(['_token' => 'fixture-token'])
            ->put($url, ['mode' => 'basic', 'approval' => '1'], $token)
            ->assertRedirect(route('admin.settings.edit').'#audiencia');
        $this->actingAs($customer)->get('/', $headers)->assertOk()->assertSee('name="storefront-audience"', false);
        $this->assertDatabaseCount('audience_daily_totals', 3);

        $this->actingAs($admin)->put($url, ['mode' => 'estimated', 'approval' => '1'], $token)->assertRedirect();
        $this->assertSame('estimated', $setting->refresh()->audienceMode());
        $this->actingAs($customer)->get('/', $headers)->assertOk();
        $this->assertDatabaseHas('audience_daily_totals', ['metric' => 'unique']);

        $this->actingAs($admin)->put($url, ['mode' => 'off'], $token)->assertRedirect();
        $this->actingAs($customer)->get('/', $headers)->assertOk()->assertDontSee('name="storefront-audience"', false);
        $this->assertNull($setting->refresh()->audience_approved_at);
        $this->assertDatabaseHas('audience_daily_totals', ['metric' => 'page', 'dimension' => 'home', 'total' => 2]);
    }

    private function enableAudience(string $mode = 'basic'): void
    {
        StoreSetting::factory()->create();
        app(StoreSettingService::class)->updateAudience($mode);
    }
}
