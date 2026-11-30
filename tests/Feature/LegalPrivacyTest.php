<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\LegalDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const BUSINESS = [
        'trade_name' => 'Loja demonstrativa', 'owner' => 'Fornecedor demonstrativo',
        'email' => 'loja@example.test', 'street' => 'Logradouro de teste', 'number' => 'S/N',
        'district' => 'Bairro de teste', 'city' => 'Município de teste', 'state' => 'SP',
        'postal_code' => '01000-000', 'country' => 'Brasil',
    ];

    public function test_only_approved_documents_with_business_details_are_indexed(): void
    {
        config(['legal.approved' => true]);
        foreach (array_keys(LegalDocuments::PAGES) as $document) {
            $this->get(route('legal.'.$document))
                ->assertOk()->assertSee('noindex, follow')->assertSeeText('Texto em revisão')
                ->assertDontSeeText('Fornecedor demonstrativo');
        }
        $this->get(route('sitemap'))->assertDontSee('/politica-de-privacidade');

        $this->saveBusiness();
        $this->get('/contato')->assertSeeText('Fornecedor demonstrativo')->assertSeeText('loja@example.test')->assertDontSeeText('CNPJ');
        $this->get('/trocas-e-devolucoes')->assertSeeText('sete dias');
        $this->get(route('sitemap'))->assertSee('/politica-de-privacidade')->assertSee('/sobre')->assertSee('/contato');
    }

    public function test_cookies_are_informational_and_search_console_token_only_appears_when_valid(): void
    {
        $this->get('/')->assertSeeText('Utilizamos cookies essenciais')->assertSeeText('Entendi')
            ->assertDontSeeText('Aceitar todos')->assertDontSee('google-site-verification');
        $this->get('/politica-de-cookies')->assertSeeText('XSRF-TOKEN')->assertSeeText('cookies opcionais');
        config(['legal.search_console_verification' => '"invalid"']);
        $this->get('/')->assertDontSee('google-site-verification');
        config(['legal.search_console_verification' => 'example-verification_1']);
        $this->get('/')->assertSee('name="google-site-verification" content="example-verification_1"', false);
        $this->get('/login')->assertDontSee('google-site-verification');
    }

    public function test_registration_records_separate_attestations_when_approved(): void
    {
        config(['legal.approved' => true]);
        $this->saveBusiness();
        $payload = [
            'name' => 'Pessoa de teste', 'email' => 'cliente@example.test',
            'password' => 'Synthetic!Password42', 'password_confirmation' => 'Synthetic!Password42',
            'terms_version' => LegalDocuments::VERSION, 'privacy_version' => LegalDocuments::VERSION,
            'accept_terms' => '1',
        ];
        $this->post(route('register.store'), $payload)->assertSessionHasErrors('acknowledge_privacy');
        $this->post(route('register.store'), $payload + ['acknowledge_privacy' => '1'])
            ->assertRedirect(route('account.orders.index'));
        $customer = User::query()->where('email', $payload['email'])->firstOrFail();
        $this->assertSame(LegalDocuments::VERSION, $customer->terms_version);
        $this->assertSame(LegalDocuments::VERSION, $customer->privacy_version);
        $this->assertNotNull($customer->terms_accepted_at);
        $this->assertNotNull($customer->privacy_acknowledged_at);
    }

    public function test_business_fields_are_editable_only_by_admins_and_hide_missing_cnpj(): void
    {
        $update = ['whatsapp_number' => '5511976543210', 'free_shipping_label' => 'Frete Grátis'];
        $this->put(route('admin.settings.update'), $update + ['business_details' => self::BUSINESS])
            ->assertRedirect(route('login'));
        $this->actingAs(User::factory()->customer()->create());
        $this->get(route('admin.settings.edit'))->assertForbidden();
        $this->put(route('admin.settings.update'), $update + ['business_details' => self::BUSINESS])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('admin.settings.edit'))->assertSeeText('CNPJ pendente para regularização');
        $this->put(route('admin.settings.update'), $update + ['business_details' => ['cnpj' => 'pendente']])
            ->assertSessionHasErrors('business_details.cnpj');
        $this->get('/')->assertDontSeeText('Fornecedor demonstrativo');
        $this->put(route('admin.settings.update'), $update + ['business_details' => self::BUSINESS])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.settings.edit'));
        $this->assertEquals(self::BUSINESS, StoreSetting::query()->sole()->business_details);
        $this->get('/')->assertSeeText('Fornecedor demonstrativo')->assertSeeText('Logradouro de teste')
            ->assertSee('"email":"loja@example.test"', false)->assertSee('"telephone":"+5511976543210"', false)
            ->assertSee('"@type":"PostalAddress"', false)->assertDontSee('"taxID"', false);
        $this->get('/contato')->assertSee('mailto:loja@example.test', false)->assertSee('https://wa.me/5511976543210');
        $this->get('/politica-de-privacidade')->assertSeeText('Texto em revisão');
        $this->put(route('admin.settings.update'), $update)->assertSessionHasNoErrors();
        $this->assertEquals(self::BUSINESS, StoreSetting::query()->sole()->business_details);
    }

    private function saveBusiness(): void
    {
        StoreSetting::factory()->create(['business_details' => self::BUSINESS]);
    }

    public function test_desktop_menu_includes_categories_beyond_the_first_six(): void
    {
        foreach (range(1, 8) as $index) {
            Category::factory()->create(['name' => "Coleção $index", 'slug' => "colecao-$index", 'sort_order' => $index, 'is_active' => true]);
        }
        $this->get('/')->assertSeeText('Mais coleções')->assertSee('categoria=colecao-8', false);
    }
}
