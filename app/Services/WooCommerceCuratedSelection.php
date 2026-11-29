<?php

namespace App\Services;

use Illuminate\Support\Str;

class WooCommerceCuratedSelection
{
    // Full exported paths are intentional. Catch-all collection names require evidence of the piece's type.
    private const CATEGORIES = [
        'ANEIS' => 'Anéis',
        'ANEIS > ALIANÇA' => 'Anéis',
        'ANEIS > ANEIS MASCULINO' => 'Anéis',
        'ARGOLAS' => 'Brincos',
        'BERLOQUES' => 'Berloques',
        'BRINCO BABY' => 'Brincos',
        'BRINCOS' => 'Brincos',
        'CHOCKER' => 'Gargantilhas',
        'COLAR' => 'Colares',
        'COLAR + GARGANTILHAS' => ['Colares', 'Gargantilhas'],
        'CONJUNTO' => 'Conjuntos',
        'CORRENTE MASCULINA' => 'Correntes',
        'CORRENTES FEMININAS' => 'Correntes',
        'ESCAPULARIO' => 'Colares',
        'FECHO' => false,
        'GARGANTILHA LETRA' => 'Gargantilhas',
        'GRAVATINHA' => ['Colares', 'Gargantilhas'],
        'LIMPA PRATA' => false,
        'PANDORAS' => ['Pulseiras', 'Berloques'],
        'PIERCING' => [],
        'PINGENTE MASCULINO' => 'Pingentes',
        'PINGENTES FEMININOS' => 'Pingentes',
        'PULSEIRA' => 'Pulseiras',
        'PULSEIRA BABY' => 'Pulseiras',
        'PULSEIRA FEMININA ESPECIAL' => 'Pulseiras',
        'PULSEIRA FEMININA ITALIANA' => 'Pulseiras',
        'PULSEIRA MASCULINA' => 'Pulseiras',
        'PULSEIRAS MASCULINAS GAVETA' => 'Pulseiras',
        'RIVIERAS' => ['Pulseiras', 'Colares', 'Gargantilhas'],
        'TERÇO' => [],
        'TORNOZELEIRA' => 'Tornozeleiras',
        'TORNOZELEIRA FEMININA ESPECIAL' => 'Tornozeleiras',
        'TRIOS' => ['Brincos'],
        'VAN CLEEF' => ['Pulseiras', 'Colares', 'Gargantilhas', 'Brincos', 'Anéis', 'Pingentes', 'Conjuntos'],
    ];

    private const TYPES = [
        'Anéis' => 'anel|anéis|alianças?',
        'Brincos' => 'brincos?|argolas?',
        'Pulseiras' => 'pulseiras?|braceletes?',
        'Berloques' => 'berloques?',
        'Colares' => 'colar|colares|escapulários?',
        'Gargantilhas' => 'gargantilhas?|choc?kers?',
        'Pingentes' => 'pingentes?',
        'Conjuntos' => 'conjuntos?',
    ];

    public function classify(array $data, bool $duplicate): array
    {
        $product = $data['product'];
        $description = $this->cleanDescription($product['description']);
        $short = $this->cleanDescription($product['short_description']);
        $text = implode("\n", [$product['name'], $product['short_description'], $product['description']]);
        $materialText = implode("\n", [$product['name'], $short, $description]);
        $errors = array_diff($data['errors'], ['campo_invalido_category', 'campo_invalido_category_slug']);
        $categories = array_map(fn ($path) => $this->category($path, $product['name']), $data['category_paths']);

        $exclusion = match (true) {
            $duplicate => 'duplicidade_no_csv',
            $errors !== [] => reset($errors),
            $this->soldByWeight($text) => 'venda_por_peso_ou_tabela',
            in_array('material_possivelmente_incompativel', $data['flags'], true)
                || preg_match('/\b(?:banhad[oa]s?|revestid[oa]s?|pratead[oa]s?)\s+(?:(?:a|em|de|com)\s+)?prata\b|\bnão\s+(?:é|contém|possui)\s+prata\b/iu', $materialText) === 1 => 'material_incompativel',
            $product['material_purity'] !== '925'
                || preg_match('/\b(?:prata\s*(?:de lei\s*)?\.?\s*925|925\s*(?:sterling|silver|prata))\b/iu', $materialText) !== 1 => 'material_nao_confirmado',
            $data['variant']['stock_quantity'] === 0 => 'estoque_zerado',
            CartService::decimalToCents($product['base_price']) === 0 => 'preco_zerado',
            in_array(false, $categories, true) => 'categoria_fora_do_catalogo',
            default => null,
        };

        $reviews = array_values(array_intersect(['estoque_elevado', 'preco_suspeito', 'promocao_requer_revisao'], $data['flags']));
        $canonical = array_values(array_unique($categories, SORT_REGULAR));
        if (count($canonical) !== 1 || ! is_string($canonical[0])) {
            $reviews[] = 'categoria_ambigua';
        } else {
            $data['category'] = $canonical[0];
            $data['category_slug'] = Str::slug($canonical[0]);
        }
        $data['product']['short_description'] = $short;
        $data['product']['description'] = $description;

        return [$data, $exclusion, $reviews];
    }

    private function category(string $path, string $name): string|false|null
    {
        $classification = self::CATEGORIES[Str::upper(trim($path))] ?? [];
        if (! is_array($classification)) {
            return $classification;
        }

        $matches = array_values(array_filter($classification, fn ($category) => preg_match('/\b(?:'.self::TYPES[$category].')\b/iu', $name) === 1));

        return count($matches) === 1 ? $matches[0] : null;
    }

    private function soldByWeight(string $text): bool
    {
        return preg_match('/
            \btabela\s+(?:vigente|do\s+dia|de\s+hoje)\b
            | \b(?:vendid[oa]s?|vend[ae]|comercializad[oa]s?|cobrad[oa]s?|precificad[oa]s?)
                \s+(?:(?:apenas|diretamente|exclusivamente)\s+)?(?:pel[oa]|por|ao|n[oa]|a)\s+(?:peso|gramas?|g)\b
            | \b(?:preço|valor|cotação|cobrança|r\$)
                [^.!?\r\n]{0,48}\s+(?:pel[oa]|por|n[oa]|ao)\s+(?:peso|gramas?|g)\b
            | \bvalor\s+informado\s+(?:é|corresponde\s+a[ol]?)\s+(?:o\s+)?peso\b
            | \b(?:preço|valor|calcul\w+)\b[^.!?\r\n]{0,44}\b(?:conforme|pela|segundo|depende\s+da)\s+(?:a\s+)?tabela\b
            | \b(?:preço|valor|r\$)[^.!?\r\n]{0,20}\s*\/\s*(?:gramas?|g)\b
            | \br\$\s*\d+(?:[,.]\d+)?\s+(?:a|o|cada|por\s+cada)\s+(?:gramas?|g)\b
            | \b(?:por\s+grama|preço\s+do\s+grama)\b
        /iux', $text) === 1;
    }

    private function cleanDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        // Remove only self-contained legacy calls to action. Measurements and descriptions in other sentences survive.
        $sentences = preg_split('/(?<=[.!?])(?=\h)|(?=\R)/u', $description) ?: [];
        $sentences = array_filter($sentences, fn ($sentence) => ! preg_match(
            '/^\s*(?:
                (?:entre\ em\ contato|fale\ conosco|faça\ seu\ pedido|compre|peça|solicite|consulte|chame|acesse)\b
                    [^.!?\r\n]*\b(?:whatsapp|atacado|loja\ virtual|site\ antigo)\b[^.!?\r\n]*
                | (?:(?:esta|essa|a)\s+(?:peça|joia)|o\s+produto)\s+faz\s+parte\s+de\s+(?:um\s+)?lote\s+(?:exclusivo\s+)?de\s+\d+\s+(?:peças|unidades)
            )[.!?]?\s*$/iux',
            $sentence,
        ));
        $result = trim(implode('', $sentences));

        return $result === '' ? null : $result;
    }
}
