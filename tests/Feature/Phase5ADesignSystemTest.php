<?php

namespace Tests\Feature;

use App\Http\Controllers\DesignSystemController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class Phase5ADesignSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_agent_skills_and_lockfile_are_installed_locally(): void
    {
        $lockPath = base_path('skills-lock.json');
        $this->assertFileExists($lockPath);

        /** @var array<string, mixed> $lock */
        $lock = json_decode(File::get($lockPath), true, 512, JSON_THROW_ON_ERROR);
        $expectedSkills = [
            'emil-design-eng',
            'animate',
            'choreograph',
            'animation-performance',
            'review-animations',
            'mobile-native',
            'break-ui',
        ];

        foreach ($expectedSkills as $skill) {
            $this->assertArrayHasKey($skill, $lock['skills'] ?? []);
            $this->assertFileExists(base_path(".agents/skills/{$skill}/SKILL.md"));
        }
    }

    public function test_design_system_showcase_renders_in_testing_and_blocks_production(): void
    {
        $response = $this->get(route('design-system.showcase'));

        $response->assertOk()
            ->assertSee('Playfair Display + Inter')
            ->assertSee('A.925')
            ->assertSee('Frete Grátis para Todo o Brasil')
            ->assertSee('Finalizar pelo WhatsApp')
            ->assertSee('Desativado nesta etapa');

        // Em produção, o controller bloqueia acesso com 404 (além da rota não ser registrada)
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $this->expectException(NotFoundHttpException::class);
            app(DesignSystemController::class)();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_reusable_blade_ui_components_render_accessible_markup_and_formatting(): void
    {
        $buttonHtml = Blade::render('<x-ui.button variant="primary">Comprar</x-ui.button>');
        $this->assertStringContainsString('min-h-[44px]', $buttonHtml);
        $this->assertStringContainsString('bg-ink', $buttonHtml);
        $this->assertStringContainsString('Comprar', $buttonHtml);

        $inputHtml = Blade::render('<x-ui.input name="cep" label="CEP" error="CEP inválido" :required="true" />');
        $this->assertStringContainsString('aria-invalid="true"', $inputHtml);
        $this->assertStringContainsString('role="alert"', $inputHtml);
        $this->assertStringContainsString('CEP inválido', $inputHtml);
        $this->assertStringContainsString('text-base sm:text-sm', $inputHtml);

        $selectHtml = Blade::render('<x-ui.select name="aro" label="Numeração" :options="[\'16\' => \'Aro 16\']" selected="16" />');
        $this->assertStringContainsString('Aro 16', $selectHtml);
        $this->assertStringContainsString('min-h-[44px]', $selectHtml);

        $priceHtml = Blade::render('<x-ui.price amount="1249.90" compare-at="1499.00" :show-free-shipping="true" />');
        $this->assertStringContainsString('price-tabular', $priceHtml);
        $this->assertStringContainsString('R$ 1.249,90', $priceHtml);
        $this->assertStringContainsString('R$ 1.499,00', $priceHtml);
        $this->assertStringContainsString('Frete Grátis', $priceHtml);

        $zeroPriceHtml = Blade::render('<x-ui.price amount="0.00" />');
        $this->assertStringContainsString('R$ 0,00', $zeroPriceHtml);

        $fallbackMediaHtml = Blade::render('<x-ui.product-media alt="Anel Prata 925" badge="Prata 925" />');
        $this->assertStringContainsString('aspect-[4/5]', $fallbackMediaHtml);
        $this->assertStringContainsString('A.925', $fallbackMediaHtml);
        $this->assertStringContainsString('Prata 925', $fallbackMediaHtml);

        $imageMediaHtml = Blade::render('<x-ui.product-media src="/storage/products/1/foto.webp" alt="Anel" :priority="true" />');
        $this->assertStringContainsString('fetchpriority="high"', $imageMediaHtml);
        $this->assertStringContainsString('loading="eager"', $imageMediaHtml);

        $alertHtml = Blade::render('<x-ui.alert variant="error" title="Atenção">Mensagem de teste</x-ui.alert>');
        $this->assertStringContainsString('role="alert"', $alertHtml);
        $this->assertStringContainsString('Mensagem de teste', $alertHtml);
    }

    public function test_compiled_assets_and_source_tokens_include_fonts_theme_and_reduced_motion_guards(): void
    {
        $css = File::get(resource_path('css/app.css'));
        $this->assertStringContainsString('@theme', $css);
        $this->assertStringContainsString('--font-display', $css);
        $this->assertStringContainsString('Playfair Display', $css);
        $this->assertStringContainsString('Inter', $css);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $css);
        $this->assertStringContainsString('[x-cloak]', $css);

        $animationsJs = File::get(resource_path('js/animations.js'));
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $animationsJs);
        $this->assertStringContainsString('ScrollTrigger', $animationsJs);
        $this->assertStringNotContainsString('pin:', $animationsJs);

        $fontsManifestPath = public_path('build/fonts-manifest.json');
        $this->assertFileExists($fontsManifestPath);
        $fontsManifest = File::get($fontsManifestPath);
        $this->assertStringContainsString('Playfair Display', $fontsManifest);
        $this->assertStringContainsString('Inter', $fontsManifest);
    }
}
