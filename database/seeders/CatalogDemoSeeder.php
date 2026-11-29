<?php

namespace Database\Seeders;

use App\View\Composers\StorefrontLayoutComposer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CatalogDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || config('store.seed_demo_catalog') !== true) {
            return;
        }

        $now = now();

        $categories = [
            [
                'name' => 'Anéis',
                'slug' => 'aneis',
                'description' => 'Anéis solitários, aparadores e designs minimalistas em Prata 925 legítima.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Brincos',
                'slug' => 'brincos',
                'description' => 'Argolas, pontos de luz e brincos delicados em Prata 925.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Correntes',
                'slug' => 'correntes',
                'description' => 'Correntes venezianas, elo português e malhas italianas em Prata 925.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Pulseiras',
                'slug' => 'pulseiras',
                'description' => 'Pulseiras finas, elos clássicos e rivieras em Prata 925.',
                'sort_order' => 4,
            ],
            [
                'name' => 'Pingentes',
                'slug' => 'pingentes',
                'description' => 'Pingentes atemporais para combinar com sua corrente em Prata 925.',
                'sort_order' => 5,
            ],
        ];

        $categoryIds = [];

        foreach ($categories as $category) {
            $existing = DB::table('categories')->where('slug', $category['slug'])->first();

            if ($existing !== null) {
                $categoryIds[$category['slug']] = $existing->id;

                continue;
            }

            $categoryIds[$category['slug']] = DB::table('categories')->insertGetId([
                'name' => $category['name'],
                'slug' => $category['slug'],
                'description' => $category['description'],
                'is_active' => true,
                'sort_order' => $category['sort_order'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        StorefrontLayoutComposer::invalidateCategoriesCacheAfterCommit();

        $products = [
            [
                'category_slug' => 'aneis',
                'name' => 'Anel Solitário Zircônia Clássica',
                'slug' => 'anel-solitario-zirconia-classica',
                'short_description' => 'Anel delicado em Prata 925 com zircônia central lapidada.',
                'description' => 'Peça confeccionada em Prata 925 legítima com acabamento polido e cravação segura.',
                'base_price' => '129.90',
                'is_featured' => true,
                'variants' => [
                    ['label' => 'Aro 14', 'sku' => 'AP-AN-SOL-14', 'price_override' => null, 'stock_quantity' => 5],
                    ['label' => 'Aro 16', 'sku' => 'AP-AN-SOL-16', 'price_override' => null, 'stock_quantity' => 3],
                    ['label' => 'Aro 18', 'sku' => 'AP-AN-SOL-18', 'price_override' => null, 'stock_quantity' => 0],
                ],
            ],
            [
                'category_slug' => 'aneis',
                'name' => 'Anel Meia Aliança Minimalista',
                'slug' => 'anel-meia-alianca-minimalista',
                'short_description' => 'Aparador fino em Prata 925 ideal para composições.',
                'description' => 'Anel meia aliança leve e versátil para uso diário ou combinação com solitários.',
                'base_price' => '98.00',
                'is_featured' => false,
                'variants' => [
                    ['label' => 'Aro 15', 'sku' => 'AP-AN-MEA-15', 'price_override' => null, 'stock_quantity' => 4],
                    ['label' => 'Aro 17', 'sku' => 'AP-AN-MEA-17', 'price_override' => null, 'stock_quantity' => 0],
                ],
            ],
            [
                'category_slug' => 'brincos',
                'name' => 'Argola Lisa Fio Redondo Média',
                'slug' => 'argola-lisa-fio-redondo-media',
                'short_description' => 'Argola clássica em Prata 925 com fecho click.',
                'description' => 'Brinco de argola polida em Prata 925 legítima, leve e confortável para o dia inteiro.',
                'base_price' => '114.90',
                'is_featured' => true,
                'variants' => [
                    ['label' => '18mm', 'sku' => 'AP-BR-ARG-18', 'price_override' => null, 'stock_quantity' => 8],
                    ['label' => '25mm', 'sku' => 'AP-BR-ARG-25', 'price_override' => '134.90', 'stock_quantity' => 2],
                ],
            ],
            [
                'category_slug' => 'brincos',
                'name' => 'Brinco Ponto de Luz 5mm',
                'slug' => 'brinco-ponto-de-luz-5mm',
                'short_description' => 'Par de brincos ponto de luz em Prata 925.',
                'description' => 'Clássico indispensável em Prata 925 com tarraxa borboleta tradicional.',
                'base_price' => '69.90',
                'is_featured' => false,
                'variants' => [
                    ['label' => 'Único', 'sku' => 'AP-BR-PDL-05', 'price_override' => null, 'stock_quantity' => 0],
                ],
            ],
            [
                'category_slug' => 'correntes',
                'name' => 'Corrente Veneziana V15 Italiana',
                'slug' => 'corrente-veneziana-v15-italiana',
                'short_description' => 'Malha veneziana fina em Prata 925 legítima.',
                'description' => 'Corrente veneziana com brilho espelhado e fecho boia reforçado.',
                'base_price' => '159.90',
                'is_featured' => true,
                'variants' => [
                    ['label' => '45cm', 'sku' => 'AP-CO-VEN-45', 'price_override' => null, 'stock_quantity' => 7],
                    ['label' => '50cm', 'sku' => 'AP-CO-VEN-50', 'price_override' => '179.90', 'stock_quantity' => 4],
                    ['label' => '60cm', 'sku' => 'AP-CO-VEN-60', 'price_override' => '209.90', 'stock_quantity' => 0],
                ],
            ],
            [
                'category_slug' => 'correntes',
                'name' => 'Corrente Elo Português Delicado',
                'slug' => 'corrente-elo-portugues-delicado',
                'short_description' => 'Corrente elo português em Prata 925 com caimento fluido.',
                'description' => 'Corrente versátil para uso solo ou com pingentes médios.',
                'base_price' => '189.00',
                'is_featured' => false,
                'variants' => [
                    ['label' => '45cm', 'sku' => 'AP-CO-EPO-45', 'price_override' => null, 'stock_quantity' => 3],
                ],
            ],
            [
                'category_slug' => 'pulseiras',
                'name' => 'Pulseira Riviera Zircônias Finas',
                'slug' => 'pulseira-riviera-zirconias-finas',
                'short_description' => 'Pulseira riviera em Prata 925 com fecho gaveta.',
                'description' => 'Acabamento de alta joalheria em Prata 925 cravejada com zircônias.',
                'base_price' => '249.90',
                'is_featured' => true,
                'variants' => [
                    ['label' => '18cm', 'sku' => 'AP-PU-RIV-18', 'price_override' => null, 'stock_quantity' => 2],
                    ['label' => '19cm', 'sku' => 'AP-PU-RIV-19', 'price_override' => null, 'stock_quantity' => 0],
                ],
            ],
            [
                'category_slug' => 'pulseiras',
                'name' => 'Pulseira Elos Coração Minimalista',
                'slug' => 'pulseira-elos-coracao-minimalista',
                'short_description' => 'Pulseira feminina em Prata 925 com medalhinha discreta.',
                'description' => 'Pulseira leve com extensor ajustável para diferentes pulsos.',
                'base_price' => '119.90',
                'is_featured' => false,
                'variants' => [
                    ['label' => '18cm + extensor', 'sku' => 'AP-PU-ELC-18', 'price_override' => null, 'stock_quantity' => 6],
                ],
            ],
            [
                'category_slug' => 'pingentes',
                'name' => 'Pingente Medalha São Bento Prata 925',
                'slug' => 'pingente-medalha-sao-bento-prata-925',
                'short_description' => 'Medalha detalhada dupla face em Prata 925.',
                'description' => 'Pingente tradicional com gravação nítida em alto relevo.',
                'base_price' => '89.90',
                'is_featured' => true,
                'variants' => [
                    ['label' => '15mm', 'sku' => 'AP-PI-MSB-15', 'price_override' => null, 'stock_quantity' => 5],
                    ['label' => '20mm', 'sku' => 'AP-PI-MSB-20', 'price_override' => '119.90', 'stock_quantity' => 0],
                ],
            ],
            [
                'category_slug' => 'pingentes',
                'name' => 'Pingente Gota Cristal Lapidada',
                'slug' => 'pingente-gota-cristal-lapidada',
                'short_description' => 'Pingente gota translúcida em Prata 925.',
                'description' => 'Design limpo e luminoso para combinar com correntes venezianas.',
                'base_price' => '79.90',
                'is_featured' => false,
                'variants' => [
                    ['label' => 'Único', 'sku' => 'AP-PI-GOT-01', 'price_override' => null, 'stock_quantity' => 9],
                ],
            ],
        ];

        foreach ($products as $product) {
            $existingProduct = DB::table('products')->where('slug', $product['slug'])->first();

            $productId = $existingProduct !== null
                ? $existingProduct->id
                : DB::table('products')->insertGetId([
                    'category_id' => $categoryIds[$product['category_slug']],
                    'name' => $product['name'],
                    'slug' => $product['slug'],
                    'short_description' => $product['short_description'],
                    'description' => $product['description'],
                    'material_purity' => '925',
                    'base_price' => $product['base_price'],
                    'is_active' => true,
                    'is_featured' => $product['is_featured'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

            foreach ($product['variants'] as $variant) {
                $variantExists = DB::table('product_variants')->where('sku', $variant['sku'])->exists();

                if ($variantExists) {
                    continue;
                }

                DB::table('product_variants')->insert([
                    'product_id' => $productId,
                    'label' => $variant['label'],
                    'sku' => $variant['sku'],
                    'price_override' => $variant['price_override'],
                    'stock_quantity' => $variant['stock_quantity'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
