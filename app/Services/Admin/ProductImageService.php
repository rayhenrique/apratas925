<?php

namespace App\Services\Admin;

use App\Exceptions\Admin\ProductImageException;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
     * Valida MIME real (finfo), assinatura/dimensões (getimagesize) e decodificação GD
     * para JPEG, PNG e WebP, rejeitando SVG, scripts e arquivos inválidos.
     *
     * @return array{mime: string, extension: string, width: int, height: int, real_path: string}
     */
    public function validateUploadedImage(UploadedFile $file): array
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
        if ($size === false || $size <= 0 || $size > $maxBytes) {
            throw new ProductImageException('A imagem excede o tamanho máximo permitido (5 MB) ou está vazia.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = strtolower((string) $finfo->file($realPath));

        $allowedMimes = (array) config('store.images.allowed_mimes', array_keys(self::MIME_EXTENSION_MAP));
        if (! in_array($detectedMime, $allowedMimes, true) || ! isset(self::MIME_EXTENSION_MAP[$detectedMime])) {
            throw new ProductImageException('Formato de imagem não permitido. Envie apenas JPEG, PNG ou WebP.');
        }

        $imageInfo = @getimagesize($realPath);
        if (! is_array($imageInfo) || count($imageInfo) < 3) {
            throw new ProductImageException('O arquivo enviado não corresponde a uma imagem válida.');
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        $imageType = (int) $imageInfo[2];

        if ((self::IMAGETYPE_MIME_MAP[$imageType] ?? null) !== $detectedMime) {
            throw new ProductImageException('O conteúdo interno da imagem diverge do tipo declarado.');
        }

        $minWidth = max(1, (int) config('store.images.min_width', 100));
        $minHeight = max(1, (int) config('store.images.min_height', 100));
        $maxWidth = max($minWidth, (int) config('store.images.max_width', 6000));
        $maxHeight = max($minHeight, (int) config('store.images.max_height', 6000));

        if ($width < $minWidth || $height < $minHeight || $width > $maxWidth || $height > $maxHeight) {
            throw new ProductImageException(
                "Dimensões da imagem ({$width}x{$height}px) fora do intervalo permitido ({$minWidth}x{$minHeight} até {$maxWidth}x{$maxHeight}px)."
            );
        }

        $gdResource = match ($detectedMime) {
            'image/jpeg' => @imagecreatefromjpeg($realPath),
            'image/png' => @imagecreatefrompng($realPath),
            'image/webp' => @imagecreatefromwebp($realPath),
            default => false,
        };

        if (! $gdResource instanceof \GdImage) {
            throw new ProductImageException('Não foi possível decodificar a imagem enviada; o arquivo pode estar corrompido.');
        }

        unset($gdResource);

        return [
            'mime' => $detectedMime,
            'extension' => self::MIME_EXTENSION_MAP[$detectedMime],
            'width' => $width,
            'height' => $height,
            'real_path' => $realPath,
        ];
    }

    /**
     * @param  array{alt_text?: string|null, is_primary?: bool, sort_order?: int|null}  $attributes
     */
    public function store(Product $product, UploadedFile $file, array $attributes = []): ProductImage
    {
        $validatedImage = $this->validateUploadedImage($file);
        $diskName = (string) config('store.images.disk', 'public');
        $disk = Storage::disk($diskName);

        $fileName = Str::uuid()->toString().'.'.$validatedImage['extension'];
        $relativePath = "products/{$product->id}/{$fileName}";

        $contents = file_get_contents($validatedImage['real_path']);
        if ($contents === false || ! $disk->put($relativePath, $contents, ['visibility' => 'public'])) {
            throw new ProductImageException('Falha ao gravar o arquivo de imagem no armazenamento público.');
        }

        try {
            return DB::transaction(function () use ($product, $relativePath, $attributes): ProductImage {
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
            if ($this->isManagedPath($relativePath) && $disk->exists($relativePath)) {
                $disk->delete($relativePath);
            }

            throw $exception;
        }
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

            $contents = file_get_contents($validatedImage['real_path']);
            if ($contents === false || ! $disk->put($newPath, $contents, ['visibility' => 'public'])) {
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
                    // Garante que o produto permaneça com uma imagem principal se possuir imagens.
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
                        if ($disk->exists($oldPath)) {
                            $disk->delete($oldPath);
                        }
                    });
                }

                return $lockedImage->fresh();
            }, attempts: 3);
        } catch (Throwable $exception) {
            if ($newPath !== null && $this->isManagedPath($newPath) && $disk->exists($newPath)) {
                $disk->delete($newPath);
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
                    if ($disk->exists($pathToDelete)) {
                        $disk->delete($pathToDelete);
                    }
                });
            }
        }, attempts: 3);
    }

    public function isManagedPath(string $path): bool
    {
        return preg_match('#^products/\d+/[a-f0-9-]{36}\.(jpg|png|webp)$#', $path) === 1;
    }
}
