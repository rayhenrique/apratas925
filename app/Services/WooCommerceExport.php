<?php

namespace App\Services;

use Generator;
use InvalidArgumentException;
use RuntimeException;
use XMLReader;

class WooCommerceExport
{
    private const WP = 'http://wordpress.org/export/1.2/';

    private const HEADERS = [
        'id' => ['ID'],
        'type' => ['Tipo', 'Type'],
        'sku' => ['SKU'],
        'name' => ['Nome', 'Name'],
        'featured' => ['Em destaque?', 'Is featured?'],
        'short' => ['Descrição curta', 'Short description'],
        'description' => ['Descrição', 'Description'],
        'stock' => ['Estoque', 'Stock'],
        'price' => ['Preço', 'Regular price'],
        'sale' => ['Preço promocional', 'Sale price'],
        'categories' => ['Categorias', 'Categories'],
        'images' => ['Imagens', 'Images'],
    ];

    public function file(string $path, int $maxBytes): string
    {
        $real = realpath($path);
        if ($real === false || ! is_file($real) || ! is_readable($real)) {
            throw new InvalidArgumentException('Informe um arquivo local legível para CSV e XML.');
        }

        $size = filesize($real);
        if ($size === false || $size < 1 || $size > $maxBytes) {
            throw new InvalidArgumentException('O tamanho do arquivo de exportação está fora do limite.');
        }

        return $real;
    }

    public function rows(string $path): Generator
    {
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Falha ao ler o CSV.');
        }

        try {
            $header = fgetcsv($stream, null, ',', '"', '');
            if (! is_array($header)) {
                throw new InvalidArgumentException('CSV sem cabeçalho.');
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $positions = [];
            foreach (self::HEADERS as $field => $aliases) {
                $matches = array_keys(array_intersect($header, $aliases));
                if (count($matches) !== 1) {
                    throw new InvalidArgumentException("Coluna WooCommerce ausente ou ambígua: {$field}.");
                }
                $positions[$field] = $matches[0];
            }
            $measurements = array_filter($header, static fn ($heading) => preg_match(
                '/^(?:Peso|Comprimento|Largura|Altura|Weight|Length|Width|Height)(?: \((?:g|kg|lb|lbs|oz|mm|cm|m|in|yd)\))?$/iuD',
                (string) $heading,
            ) === 1);
            $record = 0;
            while (($line = fgetcsv($stream, null, ',', '"', '')) !== false) {
                if ($line === [null]) {
                    continue;
                }
                $record++;
                if (count($line) !== count($header) || ! mb_check_encoding($line, 'UTF-8')) {
                    yield $record => null;

                    continue;
                }

                $row = [];
                foreach ($positions as $field => $position) {
                    $row[$field] = $line[$position];
                }
                $row['measurements'] = [];
                foreach ($measurements as $position => $heading) {
                    if (trim($line[$position]) !== '') {
                        $row['measurements'][$heading] = $line[$position];
                    }
                }
                yield $record => $row;
            }
            if (! feof($stream)) {
                throw new RuntimeException('Leitura do CSV interrompida.');
            }
        } finally {
            fclose($stream);
        }
    }

    public function xmlIndex(string $path): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader;
        $products = [];
        $images = [];
        $ambiguousImages = [];
        $items = 0;

        try {
            $options = LIBXML_NONET | (defined('LIBXML_NO_XXE') ? constant('LIBXML_NO_XXE') : 0);
            if (! $reader->open($path, null, $options)) {
                throw new InvalidArgumentException('XML inválido.');
            }
            $reader->setParserProperty(XMLReader::LOADDTD, false);
            $reader->setParserProperty(XMLReader::SUBST_ENTITIES, false);
            $reader->setParserProperty(XMLReader::VALIDATE, false);

            $item = [];
            $metaKey = '';
            $sawChannel = false;
            while ($reader->read()) {
                if (in_array($reader->nodeType, [XMLReader::DOC_TYPE, XMLReader::ENTITY_REF], true)) {
                    throw new InvalidArgumentException('DTD e entidades externas são proibidas no XML.');
                }
                if ($reader->depth === 1 && $reader->name === 'channel' && $reader->nodeType === XMLReader::ELEMENT) {
                    $sawChannel = true;
                }
                if ($reader->depth === 2 && $reader->name === 'item') {
                    if ($reader->nodeType === XMLReader::ELEMENT) {
                        $item = [];
                        $metaKey = '';
                        if (++$items > 50000) {
                            throw new InvalidArgumentException('XML excede o limite de itens.');
                        }
                    } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                        $this->indexItem($item, $products, $images, $ambiguousImages);
                    }
                }

                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->namespaceURI !== self::WP) {
                    continue;
                }
                $field = $reader->localName;
                if ($reader->depth === 3 && in_array($field, ['post_id', 'post_name', 'post_type', 'attachment_url'], true)) {
                    $item[$field] = substr($reader->readString(), 0, 4096);
                } elseif ($reader->depth === 3 && $field === 'postmeta') {
                    $metaKey = '';
                } elseif ($reader->depth === 4 && $field === 'meta_key') {
                    $metaKey = $reader->readString();
                } elseif ($reader->depth === 4 && $field === 'meta_value' && in_array($metaKey, ['_wc_attachment_source', '_wp_attached_file'], true)) {
                    $item[$metaKey] = substr($reader->readString(), 0, 4096);
                }
            }
            if (! $sawChannel || libxml_get_last_error() !== false) {
                throw new InvalidArgumentException('XML WordPress incompleto ou inválido.');
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return [$products, $images];
    }

    public function imageKey(string $url): ?string
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['host'], $parts['path'])
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        return strtolower($parts['host']).rawurldecode($parts['path']);
    }

    private function indexItem(array $item, array &$products, array &$images, array &$ambiguousImages): void
    {
        if (($item['post_type'] ?? '') === 'product' && isset($item['post_id'], $item['post_name'])) {
            $id = $item['post_id'];
            if (array_key_exists($id, $products)) {
                throw new InvalidArgumentException('XML contém identificador de produto duplicado.');
            }
            $products[$id] = $item['post_name'];
        }
        if (($item['post_type'] ?? '') !== 'attachment') {
            return;
        }

        $attachment = [
            'remote' => $item['_wc_attachment_source'] ?? '',
            'local' => $item['_wp_attached_file'] ?? '',
        ];
        foreach ([$item['attachment_url'] ?? '', $attachment['remote']] as $url) {
            $key = $this->imageKey($url);
            if ($key === null || isset($ambiguousImages[$key])) {
                continue;
            }
            if (isset($images[$key]) && $images[$key] !== $attachment) {
                unset($images[$key]);
                $ambiguousImages[$key] = true;
            } else {
                $images[$key] = $attachment;
            }
        }
    }
}
