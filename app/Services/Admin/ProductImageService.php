<?php

namespace App\Services\Admin;

use App\Exceptions\Admin\ProductImageException;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\WooCommerceImageSource;
use Closure;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductImageService
{
    private const MIME_EXTENSION_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private const IMAGETYPE_MIME_MAP = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    /**
     * Valida MIME real (finfo), assinatura/dimensões (getimagesize), limite de pixels e orçamento
     * de memória antes da decodificação GD, aplica orientação EXIF e reencodifica em canvas limpo
     * (removendo metadados EXIF/IPTC/XMP e dados residuais, preservando qualidade e transparência).
     *
     * @return array{mime: string, extension: string, width: int, height: int, sanitized_binary: string}
     */
    public function validateUploadedImage(UploadedFile $file, bool $convertToWebp = false, bool $recovery = false, ?int $resizeTo = null): array
    {
        if (! $file->isValid()) {
            throw new ProductImageException('O arquivo de imagem enviado é inválido ou falhou no upload.');
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            throw new ProductImageException('Não foi possível acessar o arquivo temporário da imagem.');
        }

        $maxBytes = max(1, (int) config('store.images.max_kb', 5120)) * 1024;
        $size = filesize($realPath);
        if ($size === false || $size <= 0 || $size > ($recovery ? WooCommerceImageSource::RECOVERY_MAX_BYTES : $maxBytes)) {
            throw new ProductImageException('A imagem excede o tamanho máximo permitido (5 MB) ou está vazia.', ProductImageException::BYTES);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = strtolower((string) $finfo->file($realPath));

        $allowedMimes = (array) config('store.images.allowed_mimes', array_keys(self::MIME_EXTENSION_MAP));
        if (! in_array($detectedMime, $allowedMimes, true) || ! isset(self::MIME_EXTENSION_MAP[$detectedMime])) {
            throw new ProductImageException('Formato de imagem não permitido. Envie apenas JPEG, PNG ou WebP.', ProductImageException::FORMAT);
        }

        $imageInfo = @getimagesize($realPath);
        if (! is_array($imageInfo) || count($imageInfo) < 3) {
            throw new ProductImageException('O arquivo enviado não corresponde a uma imagem válida.', ProductImageException::FORMAT);
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        $imageType = (int) $imageInfo[2];

        if ((self::IMAGETYPE_MIME_MAP[$imageType] ?? null) !== $detectedMime) {
            throw new ProductImageException('O conteúdo interno da imagem diverge do tipo declarado.', ProductImageException::FORMAT);
        }

        $minWidth = max(1, (int) config('store.images.min_width', 100));
        $minHeight = max(1, (int) config('store.images.min_height', 100));
        $maxWidth = max($minWidth, (int) config('store.images.max_width', 4096));
        $maxHeight = max($minHeight, (int) config('store.images.max_height', 4096));

        if ($width < $minWidth || $height < $minHeight || $width > ($recovery ? 8192 : $maxWidth) || $height > ($recovery ? 8192 : $maxHeight)) {
            throw new ProductImageException(
                "Dimensões da imagem ({$width}x{$height}px) fora do intervalo permitido ({$minWidth}x{$minHeight} até {$maxWidth}x{$maxHeight}px).",
                ProductImageException::DIMENSIONS,
            );
        }

        $maxPixels = max(10_000, (int) config('store.images.max_pixels', 12_500_000));
        if ($recovery) {
            $maxPixels = min($maxPixels, 12_500_000);
        }
        $totalPixels = $width * $height;

        if ($totalPixels <= 0 || $totalPixels > $maxPixels) {
            throw new ProductImageException(
                "A quantidade total de pixels ({$totalPixels}) excede o limite de segurança ({$maxPixels}).",
                ProductImageException::PIXELS,
            );
        }

        $legacyReason = null;
        $finalWidth = $width;
        $finalHeight = $height;
        if ($recovery) {
            $legacyReason = match (true) {
                $size > $maxBytes => 'image_bytes',
                $width > $maxWidth || $height > $maxHeight => 'image_dimensions',
                default => $this->legacyMemoryReason($totalPixels),
            };
            $longEdge = max($width, $height);
            $targetEdge = min(1600, $maxWidth, $maxHeight, $longEdge);
            $finalWidth = intdiv($width * $targetEdge, $longEdge);
            $finalHeight = intdiv($height * $targetEdge, $longEdge);
            if ($finalWidth < $minWidth || $finalHeight < $minHeight) {
                throw new ProductImageException('A imagem tratada fica abaixo das dimensões mínimas.', ProductImageException::DIMENSIONS);
            }
            // Budget the decoder, the smaller canvas, EXIF rotation and the WebP encoder.
            $this->assertMemoryBudget($totalPixels * 6 + $finalWidth * $finalHeight * 14 + 4 * 1024 * 1024, 112 * 1024 * 1024);
        } else {
            $this->assertSafeMemoryBudgetBeforeDecode($totalPixels);
        }

        $sourceImage = match ($detectedMime) {
            'image/jpeg' => @imagecreatefromjpeg($realPath),
            'image/png' => @imagecreatefrompng($realPath),
            'image/webp' => @imagecreatefromwebp($realPath),
            default => false,
        };

        if (! $sourceImage instanceof \GdImage) {
            throw new ProductImageException('Não foi possível decodificar a imagem enviada; o arquivo pode estar corrompido.', ProductImageException::DECODE);
        }

        if (! $recovery) {
            if ($detectedMime === 'image/jpeg') {
                $sourceImage = $this->applyExifOrientationIfNeeded($sourceImage, $realPath);
            }
            $finalWidth = imagesx($sourceImage);
            $finalHeight = imagesy($sourceImage);
            $longEdge = max($finalWidth, $finalHeight);
            if ($resizeTo !== null && $longEdge > $resizeTo) {
                $scale = min(1, max($resizeTo / $longEdge, $minWidth / $finalWidth, $minHeight / $finalHeight));
                $finalWidth = (int) round($finalWidth * $scale);
                $finalHeight = (int) round($finalHeight * $scale);
            }
        }

        $cleanCanvas = imagecreatetruecolor($finalWidth, $finalHeight);
        if (! $cleanCanvas instanceof \GdImage) {
            unset($sourceImage);
            throw new ProductImageException('Falha ao alocar buffer seguro para processamento da imagem.', ProductImageException::MEMORY);
        }

        if ($detectedMime === 'image/png' || $detectedMime === 'image/webp') {
            imagealphablending($cleanCanvas, false);
            imagesavealpha($cleanCanvas, true);
            $transparent = imagecolorallocatealpha($cleanCanvas, 0, 0, 0, 127);
            imagefilledrectangle($cleanCanvas, 0, 0, $finalWidth, $finalHeight, (int) $transparent);
        } else {
            $white = imagecolorallocate($cleanCanvas, 255, 255, 255);
            imagefilledrectangle($cleanCanvas, 0, 0, $finalWidth, $finalHeight, (int) $white);
        }

        $copied = $recovery || $finalWidth !== imagesx($sourceImage) || $finalHeight !== imagesy($sourceImage)
            ? imagecopyresampled($cleanCanvas, $sourceImage, 0, 0, 0, 0, $finalWidth, $finalHeight, $width, $height)
            : imagecopy($cleanCanvas, $sourceImage, 0, 0, 0, 0, $finalWidth, $finalHeight);
        if (! $copied) {
            unset($sourceImage, $cleanCanvas);
            throw new ProductImageException('Falha ao sanitizar os pixels da imagem enviada.', ProductImageException::DECODE);
        }
        unset($sourceImage);

        if ($recovery && $detectedMime === 'image/jpeg') {
            $cleanCanvas = $this->applyExifOrientationIfNeeded($cleanCanvas, $realPath);
            $finalWidth = imagesx($cleanCanvas);
            $finalHeight = imagesy($cleanCanvas);
        }
        $outputMime = ($convertToWebp || $recovery) ? 'image/webp' : $detectedMime;
        $sanitizedBinary = $this->encodeCleanCanvas($cleanCanvas, $outputMime);
        unset($cleanCanvas);
        if ($recovery && (strlen($sanitizedBinary) > $maxBytes || (@getimagesizefromstring($sanitizedBinary)[2] ?? null) !== IMAGETYPE_WEBP)) {
            throw new ProductImageException('O WebP tratado não passou na conferência final.', ProductImageException::ENCODE);
        }

        return [
            'mime' => $outputMime,
            'extension' => self::MIME_EXTENSION_MAP[$outputMime],
            'width' => $finalWidth,
            'height' => $finalHeight,
            'sanitized_binary' => $sanitizedBinary,
            ...($recovery ? ['legacy_reason' => $legacyReason] : []),
        ];
    }

    /** @return array{count: int, fileBytes: int, totalBytes: int} */
    public static function batchLimits(): array
    {
        $count = (int) config('store.images.batch_max_files', 8);
        $fileBytes = (int) config('store.images.max_kb', 5120) * 1024;
        $totalBytes = (int) config('store.images.batch_max_kb', 15360) * 1024;
        $phpFiles = (int) ini_get('max_file_uploads');
        $phpFileBytes = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $phpPostBytes = ini_parse_quantity((string) ini_get('post_max_size'));
        if ($phpPostBytes > 0) {
            $totalBytes = min($totalBytes, max(0, $phpPostBytes - 64 * 1024));
        }

        return [
            'count' => min($count, max(0, $phpFiles)),
            'fileBytes' => min($fileBytes, $totalBytes, $phpFileBytes > 0 ? $phpFileBytes : $fileBytes),
            'totalBytes' => $totalBytes,
        ];
    }

    /**
     * @param  Closure(): Product  $save
     * @param  list<UploadedFile>  $uploads
     */
    public function saveProductWithUploads(Closure $save, array $uploads, ?int $primary): Product
    {
        if ($uploads === []) {
            return DB::transaction($save, attempts: 3);
        }

        $written = [];
        try {
            return DB::transaction(function () use ($save, $uploads, $primary, &$written): Product {
                $product = $save();
                foreach ($uploads as $index => $file) {
                    try {
                        $image = $this->store($product, $file, ['is_primary' => $index === $primary], optimize: true);
                        $written[] = $image->path;
                    } catch (ProductImageException $exception) {
                        throw ValidationException::withMessages(["images.$index" => $exception->getMessage()]);
                    }
                }

                return $product;
            });
        } catch (Throwable $exception) {
            if ($written !== []) {
                $this->discardUnlinkedFiles(Storage::disk(config('store.images.disk', 'public')), $written);
            }

            throw $exception;
        }
    }

    /**
     * @param  array{alt_text?: string|null, is_primary?: bool, sort_order?: int|null}  $attributes
     */
    public function store(Product $product, UploadedFile $file, array $attributes = [], ?string $importKey = null, bool $optimize = false): ProductImage
    {
        $validatedImage = $this->validateUploadedImage(
            $file,
            convertToWebp: $importKey !== null || $optimize,
            resizeTo: $optimize ? (int) config('store.images.max_display_edge', 2400) : null,
        );
        $diskName = (string) config('store.images.disk', 'public');
        $disk = Storage::disk($diskName);

        $relativePath = $importKey === null
            ? "products/{$product->id}/".Str::uuid().'.'.$validatedImage['extension']
            : $this->importPath($product, $importKey);

        if (! $this->isManagedPath($relativePath)) {
            throw new ProductImageException('Caminho de destino da imagem inválido.');
        }

        try {
            if ($importKey === null && ! $disk->put($relativePath, $validatedImage['sanitized_binary'], ['visibility' => 'public'])) {
                throw new ProductImageException('Falha ao gravar o arquivo de imagem no armazenamento público.');
            }

            return DB::transaction(function () use ($product, $relativePath, $attributes, $importKey, $disk, $validatedImage): ProductImage {
                $lockedProduct = Product::withTrashed()
                    ->whereKey($product->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedProduct->trashed()) {
                    throw new ProductImageException('Não é permitido adicionar imagens a um produto excluído.');
                }

                $existingImages = ProductImage::query()
                    ->where('product_id', $lockedProduct->id)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($importKey !== null) {
                    if ($lockedProduct->is_active) {
                        throw new ProductImageException('Retome as fotos enquanto o produto estiver inativo.');
                    }
                    $existing = $existingImages->firstWhere('path', $relativePath);
                    if ($existing instanceof ProductImage && $disk->exists($relativePath)) {
                        return $existing;
                    }
                    if (! $disk->put($relativePath, $validatedImage['sanitized_binary'], ['visibility' => 'public'])) {
                        throw new ProductImageException('Falha ao gravar o arquivo de imagem no armazenamento público.');
                    }
                    if ($existing instanceof ProductImage) {
                        return $existing;
                    }
                }

                $wantsPrimary = (bool) ($attributes['is_primary'] ?? false);
                $hasPrimary = $existingImages->contains(fn (ProductImage $img): bool => $img->is_primary);
                $shouldBePrimary = $wantsPrimary || ! $hasPrimary;

                if ($shouldBePrimary && $existingImages->isNotEmpty()) {
                    ProductImage::query()
                        ->where('product_id', $lockedProduct->id)
                        ->update(['is_primary' => false]);
                }

                $sortOrder = isset($attributes['sort_order'])
                    ? max(0, (int) $attributes['sort_order'])
                    : (((int) $existingImages->max('sort_order')) + 1);

                return ProductImage::query()->create([
                    'product_id' => $lockedProduct->id,
                    'path' => $relativePath,
                    'alt_text' => isset($attributes['alt_text']) && trim((string) $attributes['alt_text']) !== ''
                        ? trim((string) $attributes['alt_text'])
                        : null,
                    'is_primary' => $shouldBePrimary,
                    'sort_order' => $sortOrder,
                ]);
            }, attempts: 3);
        } catch (Throwable $exception) {
            if ($importKey === null) {
                $this->discardUnlinkedFiles($disk, [$relativePath]);
            }

            throw $exception;
        }
    }

    public function importPath(Product $product, string $key): string
    {
        $hash = hash('sha256', "woocommerce:{$key}");
        $fileName = sprintf('%s-%s-8%s-8%s-%s', substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 3), substr($hash, 15, 3), substr($hash, 18, 12));

        return "products/{$product->id}/{$fileName}.webp";
    }

    public function recoveryBlock(Collection $gallery, string $path, int $position, array $originalPositions): ?string
    {
        $disk = Storage::disk(config('store.images.disk'));
        if ($gallery->contains('path', $path)) {
            return $disk->exists($path) ? 'image_already_present' : 'image_existing_record_without_file';
        }
        if ($disk->exists($path)) {
            return 'image_existing_file';
        }
        if ($gallery->contains('sort_order', $position)
            || $gallery->contains(fn (ProductImage $image): bool => ($originalPositions[$image->path] ?? null) !== $image->sort_order)
            || ($gallery->isNotEmpty() && ! $gallery->contains('is_primary', true))) {
            return 'image_gallery_manually_changed';
        }

        return null;
    }

    public function storeRecovered(Product $product, string $key, int $position, array $originalPositions, string $binary): ?string
    {
        $path = $this->importPath($product, $key);

        return DB::transaction(function () use ($product, $path, $position, $originalPositions, $binary): ?string {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->first();
            if ($locked === null) {
                return 'image_product_unavailable';
            }
            $gallery = $locked->images()->lockForUpdate()->get();
            $block = $this->recoveryBlock($gallery, $path, $position, $originalPositions);
            if ($block !== null) {
                return $block;
            }
            if ($locked->is_active && $gallery->isEmpty()) {
                return 'image_active_product_without_primary';
            }
            $disk = Storage::disk(config('store.images.disk'));
            if (! $disk->put($path, $binary, ['visibility' => 'public'])) {
                return 'image_storage';
            }
            try {
                $locked->images()->create([
                    'path' => $path,
                    'alt_text' => $locked->name,
                    'is_primary' => $gallery->isEmpty(),
                    'sort_order' => $position,
                ]);
            } catch (Throwable $exception) {
                $this->safeDeleteFromDisk($disk, $path);
                throw $exception;
            }

            return null;
        });
    }

    /**
     * @param  array{alt_text?: string|null, is_primary?: bool, sort_order?: int|null}  $attributes
     */
    public function update(
        Product $product,
        ProductImage $image,
        array $attributes,
        ?UploadedFile $replacementFile = null,
    ): ProductImage {
        $diskName = (string) config('store.images.disk', 'public');
        $disk = Storage::disk($diskName);
        $newPath = null;

        if ($replacementFile instanceof UploadedFile) {
            $validatedImage = $this->validateUploadedImage($replacementFile);
            $fileName = Str::uuid()->toString().'.'.$validatedImage['extension'];
            $newPath = "products/{$product->id}/{$fileName}";

            if (! $this->isManagedPath($newPath)) {
                throw new ProductImageException('Caminho de destino da imagem substituta inválido.');
            }

            if (! $disk->put($newPath, $validatedImage['sanitized_binary'], ['visibility' => 'public'])) {
                throw new ProductImageException('Falha ao gravar a nova imagem substituta no armazenamento público.');
            }
        }

        try {
            return DB::transaction(function () use ($product, $image, $attributes, $newPath, $disk): ProductImage {
                Product::query()
                    ->whereKey($product->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $siblings = ProductImage::query()
                    ->where('product_id', $product->id)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $lockedImage = $siblings->firstWhere('id', $image->id);
                if (! $lockedImage instanceof ProductImage) {
                    throw new ProductImageException('Imagem não encontrada para o produto especificado.');
                }

                $oldPath = $lockedImage->path;

                $altText = array_key_exists('alt_text', $attributes)
                    ? (trim((string) $attributes['alt_text']) !== '' ? trim((string) $attributes['alt_text']) : null)
                    : $lockedImage->alt_text;

                $sortOrder = array_key_exists('sort_order', $attributes) && $attributes['sort_order'] !== null
                    ? max(0, (int) $attributes['sort_order'])
                    : $lockedImage->sort_order;

                $requestedPrimary = array_key_exists('is_primary', $attributes)
                    ? (bool) $attributes['is_primary']
                    : $lockedImage->is_primary;

                $otherSiblings = $siblings->reject(fn (ProductImage $item): bool => $item->id === $lockedImage->id)->values();

                if ($requestedPrimary) {
                    ProductImage::query()
                        ->where('product_id', $product->id)
                        ->where('id', '!=', $lockedImage->id)
                        ->update(['is_primary' => false]);
                    $finalPrimary = true;
                } elseif ($otherSiblings->isEmpty()) {
                    $finalPrimary = true;
                } else {
                    $finalPrimary = false;
                    $otherHasPrimary = $otherSiblings->contains(fn (ProductImage $item): bool => $item->is_primary);
                    if (! $otherHasPrimary) {
                        /** @var ProductImage $promoted */
                        $promoted = $otherSiblings->first();
                        ProductImage::query()
                            ->whereKey($promoted->id)
                            ->update(['is_primary' => true]);
                    }
                }

                $lockedImage->forceFill([
                    'path' => $newPath ?? $oldPath,
                    'alt_text' => $altText,
                    'sort_order' => $sortOrder,
                    'is_primary' => $finalPrimary,
                ])->save();

                if ($newPath !== null && $oldPath !== $newPath && $this->isManagedPath($oldPath)) {
                    DB::afterCommit(function () use ($disk, $oldPath): void {
                        $this->safeDeleteFromDisk($disk, $oldPath);
                    });
                }

                return $lockedImage->fresh();
            }, attempts: 3);
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                $this->safeDeleteFromDisk($disk, $newPath);
            }

            throw $exception;
        }
    }

    public function setPrimary(Product $product, ProductImage $image): ProductImage
    {
        return $this->update($product, $image, ['is_primary' => true]);
    }

    public function delete(Product $product, ProductImage $image): void
    {
        $diskName = (string) config('store.images.disk', 'public');
        $disk = Storage::disk($diskName);

        DB::transaction(function () use ($product, $image, $disk): void {
            Product::query()
                ->whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $images = ProductImage::query()
                ->where('product_id', $product->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $lockedImage = $images->firstWhere('id', $image->id);
            if (! $lockedImage instanceof ProductImage) {
                throw new ProductImageException('Imagem não encontrada para exclusão.');
            }

            $wasPrimary = $lockedImage->is_primary;
            $pathToDelete = $lockedImage->path;

            $lockedImage->delete();

            if ($wasPrimary) {
                $remaining = $images
                    ->reject(fn (ProductImage $item): bool => $item->id === $lockedImage->id)
                    ->values();

                if ($remaining->isNotEmpty() && ! $remaining->contains(fn (ProductImage $item): bool => $item->is_primary)) {
                    /** @var ProductImage $nextPrimary */
                    $nextPrimary = $remaining->first();
                    ProductImage::query()
                        ->whereKey($nextPrimary->id)
                        ->update(['is_primary' => true]);
                }
            }

            if ($this->isManagedPath($pathToDelete)) {
                DB::afterCommit(function () use ($disk, $pathToDelete): void {
                    $this->safeDeleteFromDisk($disk, $pathToDelete);
                });
            }
        }, attempts: 3);
    }

    public function isManagedPath(string $path): bool
    {
        if (str_contains($path, '..') || str_contains($path, '\\') || str_contains($path, "\0")) {
            return false;
        }

        return preg_match('#^products/\d+/[a-f0-9-]{36}\.(jpg|png|webp)$#', $path) === 1;
    }

    private function assertSafeMemoryBudgetBeforeDecode(int $totalPixels): void
    {
        // Estimativa conservadora: bitmap origem (~5 bytes/px no GD) + canvas limpo (~5 bytes/px) + 2 MB de buffer
        $estimatedBytes = ($totalPixels * 10) + (2 * 1024 * 1024);
        $configuredMaxBytes = max(1024 * 1024, (int) config('store.images.max_memory_bytes', 64 * 1024 * 1024));

        $this->assertMemoryBudget($estimatedBytes, $configuredMaxBytes);
    }

    private function legacyMemoryReason(int $pixels): ?string
    {
        try {
            $this->assertSafeMemoryBudgetBeforeDecode($pixels);
        } catch (ProductImageException $exception) {
            return $exception->imageReason();
        }

        return null;
    }

    private function assertMemoryBudget(int $estimatedBytes, int $configuredMaxBytes): void
    {
        if ($estimatedBytes > $configuredMaxBytes) {
            throw new ProductImageException('A imagem exige memória excessiva para decodificação segura.', ProductImageException::MEMORY);
        }

        $phpMemoryLimit = $this->parseIniBytes((string) ini_get('memory_limit'));
        if ($phpMemoryLimit > 0) {
            $availableBytes = $phpMemoryLimit - memory_get_usage(true);
            $safetyReserve = 8 * 1024 * 1024;

            if ($estimatedBytes > ($availableBytes - $safetyReserve)) {
                throw new ProductImageException('Memória disponível insuficiente para processar esta imagem com segurança.', ProductImageException::MEMORY);
            }
        }
    }

    private function parseIniBytes(string $value): int
    {
        $trimmed = trim($value);
        if ($trimmed === '' || $trimmed === '-1') {
            return -1;
        }

        $unit = strtolower(substr($trimmed, -1));
        $number = (int) $trimmed;

        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function applyExifOrientationIfNeeded(\GdImage $image, string $realPath): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($realPath);
        $orientation = is_array($exif) && isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;

        if ($orientation <= 1 || $orientation > 8) {
            return $image;
        }

        $transformed = $image;

        switch ($orientation) {
            case 2:
                imageflip($transformed, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $rotated = imagerotate($transformed, 180, 0);
                if ($rotated instanceof \GdImage) {
                    $transformed = $rotated;
                }
                break;
            case 4:
                imageflip($transformed, IMG_FLIP_VERTICAL);
                break;
            case 5:
                imageflip($transformed, IMG_FLIP_HORIZONTAL);
                $rotated = imagerotate($transformed, 270, 0);
                if ($rotated instanceof \GdImage) {
                    $transformed = $rotated;
                }
                break;
            case 6:
                $rotated = imagerotate($transformed, -90, 0);
                if ($rotated instanceof \GdImage) {
                    $transformed = $rotated;
                }
                break;
            case 7:
                imageflip($transformed, IMG_FLIP_HORIZONTAL);
                $rotated = imagerotate($transformed, -90, 0);
                if ($rotated instanceof \GdImage) {
                    $transformed = $rotated;
                }
                break;
            case 8:
                $rotated = imagerotate($transformed, 90, 0);
                if ($rotated instanceof \GdImage) {
                    $transformed = $rotated;
                }
                break;
        }

        return $transformed;
    }

    private function encodeCleanCanvas(\GdImage $canvas, string $mime): string
    {
        $jpegQuality = max(60, min(95, (int) config('store.images.jpeg_quality', 88)));
        $webpQuality = max(60, min(95, (int) config('store.images.webp_quality', 88)));
        $pngCompression = max(0, min(9, (int) config('store.images.png_compression', 6)));

        ob_start();
        try {
            $ok = match ($mime) {
                'image/jpeg' => @imagejpeg($canvas, null, $jpegQuality),
                'image/png' => @imagepng($canvas, null, $pngCompression),
                'image/webp' => @imagewebp($canvas, null, $webpQuality),
                default => false,
            };
            $binary = ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw new ProductImageException('Falha ao reencodificar a imagem enviada.', ProductImageException::ENCODE, $exception);
        }

        if (! $ok || ! is_string($binary) || $binary === '') {
            throw new ProductImageException('Não foi possível reencodificar a imagem de forma segura.', ProductImageException::ENCODE);
        }

        return $binary;
    }

    /** @param list<string> $paths */
    private function discardUnlinkedFiles(Filesystem $disk, array $paths): void
    {
        try {
            $linked = ProductImage::query()->useWritePdo()->whereIn('path', $paths)->pluck('path')->all();
        } catch (Throwable $exception) {
            Log::warning('Não foi possível verificar os vínculos para limpar imagens após uma falha.', [
                'paths' => $paths,
                'exception_class' => $exception::class,
            ]);

            return;
        }

        foreach (array_diff($paths, $linked) as $path) {
            $this->safeDeleteFromDisk($disk, $path);
        }
    }

    private function safeDeleteFromDisk(Filesystem $disk, string $path): void
    {
        if (! $this->isManagedPath($path)) {
            return;
        }

        try {
            if ($disk->exists($path) && ! $disk->delete($path)) {
                Log::warning('O disco público recusou a remoção da imagem gerenciada.', ['path' => $path]);
            }
        } catch (Throwable $exception) {
            Log::warning('Falha ao remover arquivo de imagem gerenciado no disco público.', [
                'path' => $path,
                'exception_class' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
