<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Processing\ImageEncodingOptionsInterface;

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
        if ($encodingOptions !== null && ($quality !== null || $compressionLevel !== null || $avifSpeed !== null)) {
            throw new CompressionException('Explicit encoding options cannot be combined with convenience encoding settings.');
        }
        if ($quality !== null && ($quality < 0 || $quality > 100)) {
            throw CompressionException::invalidQuality($quality);
        }
        if ($compressionLevel !== null && ($compressionLevel < 0 || $compressionLevel > 9)) {
            throw new CompressionException('PNG compression level must be between 0 and 9.');
        }
        if ($avifSpeed !== null && ($avifSpeed < 0 || $avifSpeed > 10)) {
            throw new CompressionException('AVIF speed must be between 0 and 10.');
        }
        if ($compressionLevel !== null && ($quality !== null || $avifSpeed !== null)) {
            throw new CompressionException('PNG compression level cannot be combined with lossy codec settings.');
        }
    }
}
