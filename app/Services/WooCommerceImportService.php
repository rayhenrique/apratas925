<?php

namespace App\Services;

use App\Exceptions\Admin\ProductImageException;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Admin\AdminCatalogService;
use App\Services\Admin\ProductImageService;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class WooCommerceImportService
{
    public function __construct(
        private WooCommerceExport $export,
        private WooCommerceProductData $mapper,
        private WooCommerceImageSource $source,
        private AdminCatalogService $catalog,
        private ProductImageService $images,
        private WooCommerceCuratedSelection $curation,
    ) {}

    public function run(
        string $csv,
        string $xml,
        ?string $uploads,
        bool $apply = false,
        ?int $limit = null,
        int $batchSize = 50,
        bool $skipImages = false,
        bool $resume = false,
        ?int $probe = null,
        bool $curated = false,
    ): array {
        $start = hrtime(true);
        $csv = $this->export->file($csv, 32 * 1024 * 1024);
        $xml = $this->export->file($xml, 128 * 1024 * 1024);
        if ($uploads !== null) {
            $uploads = realpath($uploads);
            if ($uploads === false || ! is_dir($uploads) || ! is_readable($uploads)) {
                throw new InvalidArgumentException('--uploads deve apontar para uma pasta local legível.');
            }
        }

        $db = DB::connection();
        if ($apply && (app()->environment('testing') || config('app.env') === 'testing')
            && (config('app.env') !== 'testing' || $db->getDatabaseName() !== 'apratas925_testing')) {
            throw new RuntimeException('Importação de teste exige apratas925_testing.');
        }

        $stats = [
            'mode' => $apply ? 'apply' : ($probe === null ? 'dry-run' : 'probe'),
            'rows' => 0, 'eligible' => 0, 'created' => 0, 'existing' => 0, 'skipped' => 0,
            'image_writes' => 0, 'image_failures' => 0, 'probes_ok' => 0, 'probes_failed' => 0,
            'storage_bytes' => 0, 'sql_queries' => 0, 'issues' => [],
        ];
        if ($curated) {
            $stats['selection'] = [
                'selected' => 0, 'excluded' => 0, 'excluded_by_reason' => [],
                'review' => 0, 'review_by_reason' => [], 'by_category' => [],
                'price_min_cents' => null, 'price_max_cents' => null,
                'products_with_local_image' => 0, 'products_with_https_image_only' => 0,
                'local_image_references' => 0, 'https_image_references' => 0,
                'estimated_webp_bytes' => 0, 'beyond_limit' => 0,
            ];
        }
        $directory = storage_path('app/private/woocommerce-import');
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Falha ao criar a pasta de relatórios privados.');
        }
        $stats['report'] = $directory.DIRECTORY_SEPARATOR.Str::uuid().'.jsonl';
        $report = @fopen($stats['report'], 'xb');
        if ($report === false) {
            throw new RuntimeException('Falha ao criar o relatório privado.');
        }
        @chmod($stats['report'], 0600);

        $lock = null;
        $logging = $db->logging();
        $db->enableQueryLog();
        try {
            $hasCheckpoints = Schema::hasTable('woocommerce_imports');
            if ($apply) {
                if (! $hasCheckpoints || $db->getDriverName() !== 'mysql'
                    || ($curated && ! Schema::hasColumn('woocommerce_imports', 'curated'))) {
                    throw new RuntimeException('Aplique as migrations no banco MySQL de destino antes de usar --apply.');
                }
                $lock = $this->lock($db);
                $stats['sql_queries']++;
            }

            [$slugs, $attachments] = $this->export->xmlIndex($xml);
            $duplicates = $curated ? $this->duplicateIdentities($csv, $slugs) : [];
            $seenIds = $seenSkus = $seenSlugs = $categoryPaths = $imageKeys = [];
            $batch = [];
            foreach ($this->orderedRows($csv, $attachments, $curated, $uploads) as $record => [$row, $references, $availability]) {
                if (! $curated && $limit !== null && $record > $limit) {
                    break;
                }
                $stats['rows']++;
                if ($row === null) {
                    if ($curated) {
                        $this->disposition($report, $stats, ['row' => $record], 'excluded', 'csv_registro_invalido');

                        continue;
                    }
                    $stats['skipped']++;
                    $this->issue($report, $stats, ['row' => $record], 'csv_registro_invalido');

                    continue;
                }

                $data = $this->mapper->map($row, $slugs[$row['id']] ?? null);
                $data['source'] = ['row' => $record, 'legacy_id' => $data['id'], 'sku' => $row['sku']];
                foreach ($data['category_paths'] as $path) {
                    $categoryPaths[$path] = true;
                }
                $data['images'] = $references;
                foreach ($data['images'] as $reference) {
                    $imageKeys[$reference['key']] = $reference['attachment'] !== null;
                }

                $skuKey = strtolower($row['sku']);
                $slug = $data['product']['slug'];
                if ($curated) {
                    $duplicate = isset($duplicates['id'][$data['id']]) || isset($duplicates['sku'][$skuKey]) || isset($duplicates['slug'][$slug]);
                    [$data, $reason, $reviews] = $this->curation->classify($data, $duplicate);
                    $data['source']['category_paths'] = $data['category_paths'];
                    if ($reason !== null) {
                        $this->disposition($report, $stats, $data['source'], 'excluded', $reason);

                        continue;
                    }
                    if (array_sum($availability) === 0) {
                        $reviews[] = 'sem_fonte_de_foto';
                    }
                    $data['availability'] = $availability;
                    $data['review'] = $reviews;
                    $data['source_measurements'] = $row['measurements'];
                } elseif (isset($seenIds[$data['id']]) || isset($seenSkus[$skuKey]) || isset($seenSlugs[$slug])) {
                    $data['errors'][] = 'duplicidade_no_csv';
                }
                foreach ($curated ? [] : [...$data['flags'], ...$data['errors']] as $code) {
                    $this->issue($report, $stats, $data['source'], $code);
                }
                if (! $curated && $data['errors'] !== []) {
                    $stats['skipped']++;

                    continue;
                }
                $seenIds[$data['id']] = $seenSkus[$skuKey] = $seenSlugs[$slug] = true;
                $batch[] = $data;

                if (count($batch) === $batchSize) {
                    $this->processBatch($batch, $hasCheckpoints, $apply, $resume, $skipImages, $uploads, $report, $stats, $curated ? $limit : null);
                    $stats['sql_queries'] += count($db->getQueryLog());
                    $db->flushQueryLog();
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $this->processBatch($batch, $hasCheckpoints, $apply, $resume, $skipImages, $uploads, $report, $stats, $curated ? $limit : null);
            }

            if ($probe !== null) {
                $this->probe($csv, $attachments, $probe, $limit, $report, $stats);
            }
            $stats['categories'] = count($categoryPaths);
            $stats['image_references'] = count($imageKeys);
            $stats['image_references_matched'] = count(array_filter($imageKeys));
            $stats['image_references_with_original'] = count(array_filter(array_keys($imageKeys), fn ($key) => ($attachments[$key]['remote'] ?? '') !== ''));
            $stats['sql_queries'] += count($db->getQueryLog()) + ($lock === null ? 0 : 1);
            $stats['seconds'] = round((hrtime(true) - $start) / 1e9, 3);
            $stats['peak_memory_bytes'] = memory_get_peak_usage(true);
            $this->record($report, ['summary' => array_diff_key($stats, ['report' => true])]);

            return $stats;
        } finally {
            $db->flushQueryLog();
            if (! $logging) {
                $db->disableQueryLog();
            }
            fclose($report);
            if ($lock !== null) {
                [$pdo, $key] = $lock;
                $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);
            }
        }
    }

    private function lock(Connection $db): array
    {
        $pdo = $db->getPdo();
        $key = hash('sha256', 'woocommerce:'.$db->getDatabaseName());
        $statement = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute([$key]);
        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException('Já existe uma importação em execução neste banco.');
        }

        return [$pdo, $key];
    }

    private function processBatch(array $batch, bool $hasCheckpoints, bool $apply, bool $resume, bool $skipImages, ?string $uploads, $report, array &$stats, ?int $limit): void
    {
        $curated = isset($stats['selection']);
        $ids = array_column($batch, 'id');
        $skus = array_column(array_column($batch, 'variant'), 'sku');
        $slugs = array_column(array_column($batch, 'product'), 'slug');
        $checkpoints = $hasCheckpoints ? DB::table('woocommerce_imports')->whereIn('legacy_id', $ids)->get()->keyBy('legacy_id') : collect();
        $products = $resume && ! $skipImages && $checkpoints->isNotEmpty()
            ? Product::withTrashed()->with($curated ? ['images', 'category'] : ['images'])
                ->whereIn('id', $checkpoints->pluck('product_id')->filter())->get()->keyBy('id')
            : collect();
        $existingSkus = ProductVariant::withTrashed()->whereIn('sku', $skus)->pluck('sku')
            ->mapWithKeys(fn ($sku) => [strtolower($sku) => true]);
        $existingSlugs = Product::withTrashed()->whereIn('slug', $slugs)->pluck('slug')->flip();
        $categories = Category::withTrashed()->whereIn('slug', array_column($batch, 'category_slug'))->get()->keyBy('slug');

        foreach ($batch as $data) {
            $source = $data['source'];
            $checkpoint = $checkpoints->get($data['id']);
            $category = $categories->get($data['category_slug']);
            $categoryMismatch = $category !== null && ($curated
                ? Str::lower(Str::ascii($category->name)) !== Str::lower(Str::ascii($data['category']))
                : strcasecmp($category->name, $data['category']) !== 0);
            $conflict = $checkpoint === null && ($existingSkus->has(strtolower($data['variant']['sku']))
                || $existingSlugs->has($data['product']['slug'])
                || $category?->trashed() || $categoryMismatch);

            if ($curated) {
                if ($checkpoint !== null && (! ($checkpoint->curated ?? false) || $checkpoint->product_id === null || $checkpoint->sku !== $data['variant']['sku'])) {
                    $this->disposition($report, $stats, $source, 'excluded', 'registro_legado_existente_fora_da_selecao');

                    continue;
                }
                if ($conflict) {
                    $this->disposition($report, $stats, $source, 'excluded', 'conflito_catalogo_existente');

                    continue;
                }
                if ($data['review'] !== []) {
                    $this->disposition($report, $stats, $source, 'review', $data['review'][0], $data['review']);

                    continue;
                }
                if ($limit !== null && $stats['selection']['selected'] >= $limit) {
                    $this->trackSelection($data, $stats['selection']);
                    $stats['selection']['beyond_limit']++;

                    continue;
                }
            }

            if ($checkpoint !== null) {
                if ($curated) {
                    $this->trackSelection($data, $stats['selection']);
                }
                $stats['existing']++;
                $product = $products->get($checkpoint->product_id);
                if ($product !== null && ! $product->trashed() && ! $product->is_active && $checkpoint->sku === $data['variant']['sku']
                    && (! $curated || $this->canResumeCuratedImages($data, $product))) {
                    $this->processImages($data, $product, $uploads, $report, $stats);
                } elseif ($resume && ! $skipImages) {
                    $this->issue($report, $stats, $source, $curated
                        ? 'checkpoint_sem_produto_inativo_sem_edicao_manual'
                        : 'checkpoint_sem_produto_inativo_com_sku_original');
                }

                continue;
            }

            if ($conflict) {
                $stats['skipped']++;
                $this->issue($report, $stats, $source, 'conflito_catalogo_existente');

                continue;
            }

            $stats['eligible']++;
            if (! $apply) {
                if ($curated) {
                    $this->trackSelection($data, $stats['selection']);
                }

                continue;
            }

            try {
                [$product, $category] = DB::transaction(function () use ($data, $category, $curated) {
                    $category ??= $this->catalog->createCategory([
                        'name' => $data['category'], 'slug' => $data['category_slug'], 'is_active' => false,
                    ]);
                    $product = $this->catalog->createProduct(['category_id' => $category->id, ...$data['product']]);
                    $this->catalog->createVariant($product, $data['variant'], preserveSku: true);
                    DB::table('woocommerce_imports')->insert([
                        'legacy_id' => $data['id'],
                        'product_id' => $product->id,
                        'sku' => $data['variant']['sku'],
                        'category_paths' => json_encode($data['category_paths'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ...($curated ? [
                            'curated' => true,
                            'source_measurements' => json_encode((object) $data['source_measurements'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ] : []),
                    ]);

                    return [$product, $category];
                }, attempts: 3);
            } catch (UniqueConstraintViolationException) {
                if ($curated) {
                    $this->disposition($report, $stats, $source, 'excluded', 'conflito_catalogo_concorrente');

                    continue;
                }
                $stats['skipped']++;
                $this->issue($report, $stats, $source, 'conflito_catalogo_concorrente');

                continue;
            }

            $categories->put($data['category_slug'], $category);
            $stats['created']++;
            if ($curated) {
                $this->trackSelection($data, $stats['selection']);
            }
            if (! $skipImages) {
                $product->setRelation('images', collect());
                $this->processImages($data, $product, $uploads, $report, $stats);
            }
        }
    }

    private function duplicateIdentities(string $csv, array $slugs): array
    {
        $seen = $duplicates = [];
        foreach ($this->export->rows($csv) as $row) {
            if ($row === null) {
                continue;
            }
            $keys = [
                'id' => (string) (int) $row['id'],
                'sku' => strtolower($row['sku']),
                'slug' => $this->mapper->slug($row, $slugs[$row['id']] ?? null),
            ];
            foreach ($keys as $field => $key) {
                if ($key === '' || ($field === 'id' && $key === '0')) {
                    continue;
                }
                if (isset($seen[$field][$key])) {
                    $duplicates[$field][$key] = true;
                }
                $seen[$field][$key] = true;
            }
        }

        return $duplicates;
    }

    private function orderedRows(string $csv, array $attachments, bool $curated, ?string $uploads): Generator
    {
        // Re-read the stream to give local photos precedence without buffering the catalog.
        $lanes = $curated && $uploads !== null ? [true, false] : [null];
        foreach ($lanes as $requiresLocal) {
            foreach ($this->export->rows($csv) as $record => $row) {
                $references = $this->imageReferences($row['images'] ?? '', $attachments);
                $availability = ['local' => 0, 'https' => 0];
                if ($curated) {
                    foreach ($references as $reference) {
                        $attachment = $reference['attachment'];
                        if ($attachment === null) {
                            continue;
                        }
                        $path = $this->source->localPath($uploads, $attachment['local']);
                        $size = $path === null ? false : @filesize($path);
                        if ($size !== false && $size > 0 && $size <= (int) config('store.images.max_kb', 5120) * 1024) {
                            $availability['local']++;
                        } elseif ($path === null && $this->source->canRequest($attachment['remote'])) {
                            $availability['https']++;
                        }
                    }
                }

                if ($requiresLocal === null || $requiresLocal === ($availability['local'] > 0)) {
                    yield $record => [$row, $references, $availability];
                }
            }
        }
    }

    private function disposition($report, array &$stats, array $source, string $type, string $reason, array $details = []): void
    {
        $stats['selection'][$type]++;
        $byReason = &$stats['selection'][$type.'_by_reason'];
        $byReason[$reason] = ($byReason[$reason] ?? 0) + 1;
        $this->issue($report, $stats, [...$source, 'disposition' => $type, 'reasons' => $details ?: [$reason]], $reason);
    }

    private function trackSelection(array $data, array &$selection): void
    {
        $selection['selected']++;
        $category = $data['category'];
        $selection['by_category'][$category] = ($selection['by_category'][$category] ?? 0) + 1;
        $price = CartService::decimalToCents($data['product']['base_price']);
        $selection['price_min_cents'] = min($selection['price_min_cents'] ?? $price, $price);
        $selection['price_max_cents'] = max($selection['price_max_cents'] ?? $price, $price);
        $availability = $data['availability'];
        $selection[$availability['local'] > 0 ? 'products_with_local_image' : 'products_with_https_image_only']++;
        $selection['local_image_references'] += $availability['local'];
        $selection['https_image_references'] += $availability['https'];
        // Rounded mean of rendered WebP bytes from the v0.3.0 pilot, not a transfer or disk quota.
        $selection['estimated_webp_bytes'] += array_sum($availability) * 280_000;
    }

    private function canResumeCuratedImages(array $data, Product $product): bool
    {
        $source = $data['product'];
        if (! $product->created_at?->equalTo($product->updated_at)
            || $product->category?->slug !== $data['category_slug']
            || CartService::decimalToCents($product->base_price) !== CartService::decimalToCents($source['base_price'])) {
            return false;
        }
        foreach (['name', 'slug', 'short_description', 'description', 'material_purity', 'is_featured'] as $attribute) {
            if ($product->{$attribute} !== $source[$attribute]) {
                return false;
            }
        }

        $paths = array_column($data['images'], 'position', 'key');
        $expected = [];
        foreach ($paths as $key => $position) {
            $expected[$this->images->importPath($product, $key)] = $position;
        }
        $first = $product->images->first();

        return $product->images->every(fn ($image) => ($expected[$image->path] ?? null) === $image->sort_order
            && $image->alt_text === $source['name']
            && $image->is_primary === ($first?->id === $image->id));
    }

    private function imageReferences(string $csvField, array $attachments): array
    {
        $references = [];
        foreach (explode(',', $csvField) as $position => $value) {
            $url = trim($value);
            if ($url === '') {
                continue;
            }

            $key = $this->export->imageKey($url) ?? hash('sha256', $url);
            $references[$key] ??= [
                'key' => $key,
                'position' => $position,
                'attachment' => $attachments[$key] ?? null,
            ];
        }

        return $references;
    }

    private function processImages(array $data, Product $product, ?string $uploads, $report, array &$stats): void
    {
        $disk = Storage::disk(config('store.images.disk'));
        $paths = $product->images->pluck('path')->flip();
        foreach ($data['images'] as $reference) {
            $key = $reference['key'];
            $path = $this->images->importPath($product, $key);
            if ($paths->has($path) && $disk->exists($path)) {
                continue;
            }
            $attachment = $reference['attachment'];
            $position = $reference['position'];
            try {
                if ($attachment === null) {
                    throw new RuntimeException('image_attachment_unmatched');
                }
                $localPath = $this->source->localPath($uploads, $attachment['local']);
                $this->source->withFile($localPath, $attachment['remote'], fn ($file) => $this->images->store(
                    $product,
                    $file,
                    ['alt_text' => $product->name, 'is_primary' => $position === 0, 'sort_order' => $position],
                    importKey: $key,
                ));
                $stats['image_writes']++;
                $stats['storage_bytes'] += $disk->size($path);
            } catch (ProductImageException) {
                $stats['image_failures']++;
                $this->issue($report, $stats, [...$data['source'], 'position' => $position], 'image_validation_or_storage');
            } catch (RuntimeException $exception) {
                if ($exception::class !== RuntimeException::class) {
                    throw $exception;
                }

                $stats['image_failures']++;
                $this->issue($report, $stats, [...$data['source'], 'position' => $position], $exception->getMessage());
            }
        }
    }

    private function probe(string $csv, array $attachments, int $count, ?int $limit, $report, array &$stats): void
    {
        $seen = [];
        foreach ($this->export->rows($csv) as $record => $row) {
            if ($limit !== null && $record > $limit) {
                return;
            }
            foreach ($this->imageReferences($row['images'] ?? '', $attachments) as $reference) {
                $remote = $reference['attachment']['remote'] ?? '';
                if ($remote === '' || isset($seen[$remote])) {
                    continue;
                }
                $seen[$remote] = true;
                try {
                    $this->source->probe($remote);
                    $stats['probes_ok']++;
                } catch (RuntimeException $exception) {
                    $stats['probes_failed']++;
                    $this->issue($report, $stats, ['row' => $record, 'position' => $reference['position']], $exception->getMessage());
                }
                if (count($seen) === $count) {
                    return;
                }
            }
        }
    }

    private function issue($report, array &$stats, array $source, string $code): void
    {
        $stats['issues'][$code] = ($stats['issues'][$code] ?? 0) + 1;
        $this->record($report, [...$source, 'code' => $code]);
    }

    private function record($report, array $data): void
    {
        $line = json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
        if (fwrite($report, $line) !== strlen($line)) {
            throw new RuntimeException('Falha ao gravar o relatório privado.');
        }
    }
}
