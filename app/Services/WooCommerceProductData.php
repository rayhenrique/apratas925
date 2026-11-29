<?php

namespace App\Services;

use App\Services\Admin\AdminCatalogService;
use App\Services\Admin\InventoryService;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class WooCommerceProductData
{
    public function map(array $row, ?string $legacySlug): array
    {
        $name = $this->plainText($row['name']);
        $short = $this->plainText($row['short']);
        $description = $this->plainText($row['description']);
        $text = implode("\n", [$name, $short, $description, $row['categories']]);
        $flags = [];
        $errors = [];

        $id = filter_var($row['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $sku = $row['sku'];
        $paths = preg_split('/(?<!\\\\),/', $row['categories']) ?: [];
        $paths = array_values(array_unique(array_filter(array_map(
            fn (string $path): string => $this->plainText(str_replace('\,', ',', trim($path))),
            $paths,
        ))));
        $category = $paths[0] ?? '';
        $categorySlug = Str::slug($category);
        $slug = $this->slug($row, $legacySlug);

        $price = str_replace(',', '.', trim($row['price']));
        $validPrice = preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $price);
        if (! $validPrice) {
            $errors[] = 'preco_invalido_ou_precisao_excedida';
        } elseif (CartService::decimalToCents($price) < 1000 || CartService::decimalToCents($price) >= 100000) {
            $flags[] = 'preco_suspeito';
        }
        if (trim($row['sale']) !== '') {
            $flags[] = 'promocao_requer_revisao';
        }

        $stock = filter_var($row['stock'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => InventoryService::MAX_STOCK_QUANTITY]]);
        if ($stock === false) {
            $errors[] = trim($row['stock']) === '' ? 'estoque_ausente' : 'estoque_invalido';
        } elseif ($stock >= 1000) {
            $flags[] = 'estoque_elevado';
        }

        $legacyText = html_entity_decode(strip_tags($row['name'].' '.$row['short'].' '.$row['description']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/por (peso|grama|g\b)|pelo peso|tabela (vigente|do dia|atual)|preço.+peso|valor.+peso/iu', $legacyText)) {
            $flags[] = 'possivel_venda_por_peso';
        }

        $incompatible = preg_match('/\b(?:aço(?: inox(?:idável)?)?|prata\s*(?:950|999|800)|alpaca|latão|folhead[oa]s?|bijuteria|ouro\s*(?:18\s*k|750))\b/iu', $text);
        $material = AdminCatalogService::UNVERIFIED_MATERIAL;
        if ($incompatible) {
            $flags[] = 'material_possivelmente_incompativel';
        } elseif (preg_match('/\b(?:prata\s*(?:de lei\s*)?(?:\.\s*)?925|925\s*(?:sterling|silver|prata))\b/iu', $text)) {
            $material = '925';
        } else {
            $flags[] = 'material_nao_confirmado';
        }

        if ($row['type'] !== 'simple') {
            $errors[] = 'tipo_nao_suportado';
        }
        if (count($paths) > 1) {
            $flags[] = 'categorias_multiplas';
        }
        if ($legacySlug === null) {
            $flags[] = 'slug_derivado_do_nome';
        }

        $product = [
            'name' => $name,
            'slug' => $slug,
            'short_description' => $short !== '' ? $short : null,
            'description' => $description !== '' ? $description : null,
            'material_purity' => $material,
            'base_price' => $price,
            'is_active' => false,
            'is_featured' => $row['featured'] === '1',
        ];
        $variant = [
            'sku' => $sku,
            'label' => 'Padrão',
            'stock_quantity' => $stock,
            'is_active' => false,
        ];

        $validation = Validator::make(
            ['id' => $id ?: null, 'category' => $category, 'category_slug' => $categorySlug, ...$product, ...$variant],
            [
                'id' => ['required', 'integer', 'min:1'],
                'name' => ['required', 'string', 'min:2', 'max:150'],
                'slug' => ['required', 'string', 'min:2', 'max:170', 'alpha_dash:ascii'],
                'short_description' => ['nullable', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:10000'],
                'sku' => ['required', 'string', 'min:2', 'max:80', 'regex:/^[a-zA-Z0-9._-]+$/D'],
                'category' => ['required', 'string', 'min:2', 'max:100'],
                'category_slug' => ['required', 'string', 'min:2', 'max:120'],
            ],
        );
        foreach (array_keys($validation->errors()->messages()) as $field) {
            $errors[] = "campo_invalido_{$field}";
        }

        return [
            'id' => $id,
            'product' => $product,
            'variant' => $variant,
            'category' => $category,
            'category_slug' => $categorySlug,
            'category_paths' => $paths,
            'flags' => $flags,
            'errors' => $errors,
        ];
    }

    public function slug(array $row, ?string $legacySlug): string
    {
        return Str::slug(rawurldecode($legacySlug ?: $this->plainText($row['name'])));
    }

    private function plainText(string $html): string
    {
        if ($html === '') {
            return '';
        }

        if (! str_contains($html, '<')) {
            return $this->cleanText(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $html = preg_replace('~</(?:p|div|li|h[1-6])\s*>|<br\s*/?>~i', "$0\n", $html);
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//script|//style|//iframe|//object|//embed|//svg|//template|//noscript') as $node) {
            $node->parentNode?->removeChild($node);
        }

        return $this->cleanText($document->textContent);
    }

    private function cleanText(string $text): string
    {
        // Retain the reader-facing text of enclosing shortcodes, removing their delimiters.
        $text = preg_replace('/\[(?:\/)?[a-z][\w-]*(?:\s+[^\]\r\n]*)?\/?\]/iu', '', $text);
        $text = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', '', $text);

        return trim($text);
    }
}
