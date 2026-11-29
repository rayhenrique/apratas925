<?php

namespace App\Exceptions\Admin;

class ProductImageException extends AdminDomainException
{
    public const BYTES = 1;

    public const FORMAT = 2;

    public const DIMENSIONS = 3;

    public const PIXELS = 4;

    public const MEMORY = 5;

    public const DECODE = 6;

    public const ENCODE = 7;

    public function imageReason(): string
    {
        return match ($this->getCode()) {
            self::BYTES => 'image_bytes',
            self::FORMAT => 'image_format',
            self::DIMENSIONS => 'image_dimensions',
            self::PIXELS => 'image_pixels',
            self::MEMORY => 'image_memory',
            self::DECODE => 'image_decode',
            self::ENCODE => 'image_encode',
            default => 'image_file',
        };
    }
}
