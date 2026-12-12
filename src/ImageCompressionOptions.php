<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Processing\ImageEncodingOptionsInterface;
use Componenta\Image\Processing\ImageEncodingValidator;

final readonly class ImageCompressionOptions
{
    /** @throws CompressionException */
    public function __construct(
        public ?int $quality = null,
        public ?int $compressionLevel = null,
        public ?int $avifSpeed = null,
        public bool $onlyIfSmaller = false,
        public ?ImageEncodingOptionsInterface $encodingOptions = null,
    ) {
        $error = ImageEncodingValidator::firstError($quality, $compressionLevel, $avifSpeed, $encodingOptions);
        if ($error !== null) {
            throw new CompressionException($error);
        }
    }
}
