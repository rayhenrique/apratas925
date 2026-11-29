<?php

namespace App\Services;

use App\Exceptions\Admin\ProductImageException;
use App\Models\Product;
use App\Services\Admin\ProductImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class WooCommerceImageRecovery
{
    public function __construct(
        private WooCommerceExport $export,
        private WooCommerceImageSource $source,
        private ProductImageService $images,
    ) {}

    public function run(string $csv, string $xml, string $report, ?string $uploads, ?int $limit, bool $apply): array
    {
        $start = hrtime(true);
        $csv = $this->export->file($csv, 32 * 1024 * 1024);
        $xml = $this->export->file($xml, 128 * 1024 * 1024);
        $report = $this->export->file($report, 32 * 1024 * 1024);
        if ($uploads !== null) {
            $uploads = realpath($uploads);
            if ($uploads === false || ! is_dir($uploads)) {
                throw new InvalidArgumentException('--uploads deve apontar para uma pasta local.');
            }
        }
        if ($apply && (app()->environment('testing') || config('app.env') === 'testing')
            && (config('app.env') !== 'testing' || DB::connection()->getDatabaseName() !== 'apratas925_testing')) {
            throw new RuntimeException('A recuperação de teste exige apratas925_testing.');
        }

        $pending = $this->pending($report);
        [, $attachments] = $this->export->xmlIndex($xml);
        $directory = storage_path('app/private/woocommerce-import');
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Falha ao criar a pasta de relatórios privados.');
        }
        $outputPath = $directory.DIRECTORY_SEPARATOR.Str::uuid().'-recovery.jsonl';
        $output = @fopen($outputPath, 'xb');
        if ($output === false) {
            throw new RuntimeException('Falha ao criar o relatório privado de recuperação.');
        }
        @chmod($outputPath, 0600);

        $stats = [
            'mode' => $apply ? 'apply-recovery' : 'inspect-recovery',
            'pending' => array_sum(array_map('count', $pending)), 'processed' => 0,
            'recovered' => 0, 'recoverable' => 0, 'unrecoverable' => 0,
            'preserved' => 0, 'bytes' => 0, 'reasons' => [], 'original_diagnoses' => [],
        ];

        try {
            foreach ($this->export->rows($csv) as $number => $row) {
                if (! isset($pending[$number])) {
                    continue;
                }
                $references = $this->references($row['images'] ?? '');
                $checkpoint = $row === null ? null : DB::table('woocommerce_imports')
                    ->where('legacy_id', $row['id'])->where('curated', true)->first();
                $product = $checkpoint?->product_id ? Product::query()->with('images')->find($checkpoint->product_id) : null;
                foreach ($pending[$number] as $position => $event) {
                    if ($limit !== null && $stats['processed'] >= $limit) {
                        break 2;
                    }
                    if ($product === null || (string) $checkpoint->legacy_id !== (string) $event['legacy_id']
                        || $row['sku'] !== $event['sku'] || $row['sku'] !== $checkpoint->sku || ! isset($references[$position])) {
                        $result = ['status' => 'unrecoverable', 'code' => 'image_source_mismatch'];
                    } else {
                        $result = $this->recover($product, $references, $position, $attachments, $uploads, $apply);
                    }
                    $this->track($output, $stats, $event, $result);
                    if ($apply && $result['status'] === 'recovered') {
                        $product->load('images');
                    }
                }
                unset($pending[$number]);
            }
            foreach ($pending as $events) {
                foreach ($events as $event) {
                    if ($limit !== null && $stats['processed'] >= $limit) {
                        break 2;
                    }
                    $this->track($output, $stats, $event, ['status' => 'unrecoverable', 'code' => 'image_source_mismatch']);
                }
            }
            $stats['seconds'] = round((hrtime(true) - $start) / 1e9, 3);
            $stats['peak_memory_bytes'] = memory_get_peak_usage(true);
            $this->write($output, ['summary' => $stats]);

            return $stats + ['report' => $outputPath];
        } finally {
            fclose($output);
        }
    }

    private function pending(string $path): array
    {
        $input = @fopen($path, 'rb');
        if ($input === false) {
            throw new InvalidArgumentException('Relatório de origem ilegível.');
        }
        $pending = [];
        try {
            while (($line = fgets($input, 65536)) !== false) {
                $event = json_decode($line, true);
                if (! is_array($event)) {
                    throw new InvalidArgumentException('O relatório precisa ser um JSONL completo e válido.');
                }
                if (! str_starts_with((string) ($event['code'] ?? ''), 'image_')
                    || (isset($event['status']) && $event['status'] !== 'unrecoverable')) {
                    continue;
                }
                if (! is_int($event['row'] ?? null) || $event['row'] < 1
                    || ! is_int($event['legacy_id'] ?? null) || $event['legacy_id'] < 1
                    || ! is_int($event['position'] ?? null) || $event['position'] < 0 || ! is_string($event['sku'] ?? null)) {
                    throw new InvalidArgumentException('Ocorrência de imagem sem linha, identificação legada, SKU ou posição válidos.');
                }
                $pending[$event['row']][$event['position']] = [
                    'row' => $event['row'], 'legacy_id' => $event['legacy_id'], 'position' => $event['position'],
                    'sku' => $event['sku'], 'previous_code' => $event['code'],
                ];
            }
            if (! feof($input)) {
                throw new InvalidArgumentException('Falha ao ler relatório.');
            }
        } finally {
            fclose($input);
        }

        return $pending;
    }

    private function references(string $urls): array
    {
        $keys = [];
        foreach (explode(',', $urls) as $position => $url) {
            $url = trim($url);
            if ($url !== '') {
                $key = $this->export->imageKey($url) ?? hash('sha256', $url);
                $keys[$key] ??= $position;
            }
        }

        return array_flip($keys);
    }

    private function recover(Product $product, array $references, int $position, array $attachments, ?string $uploads, bool $apply): array
    {
        $start = hrtime(true);
        $key = $references[$position];
        $positions = [];
        foreach ($references as $order => $reference) {
            $positions[$this->images->importPath($product, $reference)] = $order;
        }
        $path = $this->images->importPath($product, $key);
        $block = $this->images->recoveryBlock($product->images, $path, $position, $positions);
        if ($block !== null || ($product->is_active && $product->images->isEmpty())) {
            return $this->blocked($block ?? 'image_active_product_without_primary');
        }
        $attachment = $attachments[$key] ?? null;
        if ($attachment === null) {
            return ['status' => 'unrecoverable', 'code' => 'image_attachment_unmatched'];
        }

        try {
            $localPath = $this->source->localPath($uploads, $attachment['local']);
            $image = $this->source->withFile($localPath, $attachment['remote'],
                fn (UploadedFile $file) => $this->images->validateUploadedImage($file, recovery: true), recovery: true);
        } catch (ProductImageException $exception) {
            return ['status' => 'unrecoverable', 'code' => $exception->imageReason()];
        } catch (RuntimeException $exception) {
            if ($exception::class !== RuntimeException::class || ! str_starts_with($exception->getMessage(), 'image_')) {
                throw $exception;
            }

            return ['status' => 'unrecoverable', 'code' => $exception->getMessage()];
        }
        if (hrtime(true) - $start > 25_000_000_000) {
            return ['status' => 'unrecoverable', 'code' => 'image_time_budget'];
        }

        if ($apply) {
            $block = $this->images->storeRecovered($product, $key, $position, $positions, $image['sanitized_binary']);
            if ($block !== null) {
                return $this->blocked($block);
            }
        }

        return [
            'status' => $apply ? 'recovered' : 'recoverable',
            'legacy_reason' => $image['legacy_reason'],
            'width' => $image['width'], 'height' => $image['height'], 'bytes' => strlen($image['sanitized_binary']),
        ];
    }

    private function blocked(string $code): array
    {
        return ['status' => $code === 'image_storage' ? 'unrecoverable' : 'preserved', 'code' => $code];
    }

    private function track($output, array &$stats, array $event, array $result): void
    {
        $stats['processed']++;
        $stats[$result['status']]++;
        $stats['bytes'] += $result['bytes'] ?? 0;
        if (isset($result['code'])) {
            $code = $result['code'];
            $stats['reasons'][$code] = ($stats['reasons'][$code] ?? 0) + 1;
        }
        $legacy = $result['legacy_reason'] ?? match ($event['previous_code']) {
            'image_transfer_63' => 'image_bytes',
            'image_validation_or_storage' => $result['status'] === 'unrecoverable' ? ($result['code'] ?? 'unconfirmed') : 'unconfirmed',
            default => $event['previous_code'],
        };
        $stats['original_diagnoses'][$legacy] = ($stats['original_diagnoses'][$legacy] ?? 0) + 1;
        $this->write($output, $event + $result + ['original_diagnosis' => $legacy]);
    }

    private function write($output, array $record): void
    {
        $line = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
        if (fwrite($output, $line) !== strlen($line)) {
            throw new RuntimeException('Falha ao gravar o relatório privado.');
        }
    }
}
