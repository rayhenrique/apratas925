<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class DesignSystemController extends Controller
{
    public function __invoke(): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $palette = [
            ['name' => 'Alabaster', 'token' => '--color-alabaster', 'hex' => '#FAFAFA', 'usage' => 'Fundo principal da loja', 'dark' => false],
            ['name' => 'Linen', 'token' => '--color-linen', 'hex' => '#F5F4F0', 'usage' => 'Seções alternadas e fallback A.925', 'dark' => false],
            ['name' => 'Surface', 'token' => '--color-surface', 'hex' => '#FFFFFF', 'usage' => 'Cards, formulários e gavetas', 'dark' => false],
            ['name' => 'Media', 'token' => '--color-media', 'hex' => '#F7F7F5', 'usage' => 'Container de foto 4:5', 'dark' => false],
            ['name' => 'Ink', 'token' => '--color-ink', 'hex' => '#141414', 'usage' => 'Texto principal e CTAs primários', 'dark' => true],
            ['name' => 'Graphite', 'token' => '--color-graphite', 'hex' => '#52525B', 'usage' => 'Texto secundário (contraste AA/AAA)', 'dark' => true],
            ['name' => 'Silver', 'token' => '--color-silver', 'hex' => '#C4C7CE', 'usage' => 'Acentos metálicos e hover de borda', 'dark' => false],
            ['name' => 'Hairline', 'token' => '--color-hairline', 'hex' => '#E8E6E1', 'usage' => 'Borda sutil 1px em fotos e cards', 'dark' => false],
            ['name' => 'Divider', 'token' => '--color-divider', 'hex' => '#E5E5E0', 'usage' => 'Divisores horizontais editoriais', 'dark' => false],
        ];

        $sampleCards = [
            [
                'category' => 'Anéis',
                'name' => 'Anel Solitário Prata 925',
                'badge' => 'Prata 925',
                'badgeVariant' => 'silver',
                'availability' => 'Disponível',
                'availabilityVariant' => 'available',
                'price' => '189.90',
                'compareAt' => null,
                'meta' => 'Aros 14 ao 22 · Estoque real',
            ],
            [
                'category' => 'Correntes',
                'name' => 'Corrente Veneziana 45cm',
                'badge' => 'Últimas 2 un.',
                'badgeVariant' => 'low-stock',
                'availability' => 'Últimas unidades',
                'availabilityVariant' => 'low-stock',
                'price' => '249.90',
                'compareAt' => '289.90',
                'meta' => '45cm / 50cm · Fecho italiano',
            ],
            [
                'category' => 'Brincos',
                'name' => 'Argola Click Cravejada',
                'badge' => 'Esgotado',
                'badgeVariant' => 'sold-out',
                'availability' => 'Esgotado',
                'availabilityVariant' => 'sold-out',
                'price' => '159.00',
                'compareAt' => null,
                'meta' => 'Reposição em breve',
            ],
            [
                'category' => 'Pulseiras',
                'name' => 'Pulseira Elo Português',
                'badge' => 'Prata 925',
                'badgeVariant' => 'silver',
                'availability' => 'Disponível',
                'availabilityVariant' => 'available',
                'price' => '219.50',
                'compareAt' => null,
                'meta' => '18cm · Frete Grátis Nacional',
            ],
        ];

        $stressCards = [
            [
                'category' => 'Coleção Exclusiva Alta Joalheria Artesanal',
                'name' => 'Anel Solitário Cravejado em Zircônia Cúbica Brilhante com Acabamento Polido Espelhado e Aro Anatômico Reforçado',
                'badge' => 'Edição Numerada Prata 925',
                'badgeVariant' => 'silver',
                'availability' => 'Últimas 2 unidades em estoque',
                'availabilityVariant' => 'low-stock',
                'price' => '12490.00',
                'compareAt' => '14990.00',
                'meta' => 'SKU-EXTREMO-SEM-ESPACO-AP925-SOLITARIO-ARO-24-EDICAO-LIMITADA',
            ],
            [
                'category' => 'A',
                'name' => 'G',
                'badge' => 'Prata 925',
                'badgeVariant' => 'silver',
                'availability' => 'Disponível',
                'availabilityVariant' => 'available',
                'price' => '0.00',
                'compareAt' => null,
                'meta' => 'Brinde promocional (R$ 0,00)',
            ],
            [
                'category' => 'Correntes & Escapulários',
                'name' => 'Corrente Veneziana Extraordinariamente Longa de Prata 925 Legítima 70cm com Pingente Dupla Face',
                'badge' => 'Indisponível no momento',
                'badgeVariant' => 'sold-out',
                'availability' => 'Esgotado',
                'availabilityVariant' => 'sold-out',
                'price' => '999999.99',
                'compareAt' => null,
                'meta' => 'Teste de preço extremo com tabular-nums',
            ],
            [
                'category' => 'Brincos',
                'name' => 'Argola Minimalista Prata 925 Legítima — Ólafur & Wiśniewska-Kowalczyk',
                'badge' => 'Prata 925',
                'badgeVariant' => 'dark',
                'availability' => 'Disponível',
                'availabilityVariant' => 'available',
                'price' => '349.90',
                'compareAt' => null,
                'meta' => 'Teste de diacríticos e hifens',
            ],
        ];

        return view('design-system.showcase', [
            'palette' => $palette,
            'sampleCards' => $sampleCards,
            'stressCards' => $stressCards,
            'mercadoPagoEnabled' => (bool) config('store.checkout.mercado_pago_enabled', false),
        ]);
    }
}
