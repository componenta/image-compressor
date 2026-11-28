<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor;

use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\Factory\GdAvifCompressorFactory;
use Componenta\Image\Compressor\Factory\GdJpegCompressorFactory;
use Componenta\Image\Compressor\Factory\GdPngCompressorFactory;
use Componenta\Image\Compressor\Factory\GdWebPCompressorFactory;
use Componenta\Image\Compressor\Factory\ImageCompressorFactory;

final class ImageCompressorConfigProvider extends \Componenta\Config\ConfigProvider
{
    #[\Override]
    protected function getFactories(): array
    {
        return [
            ImageCompressor::class => ImageCompressorFactory::class,
            GdAvifCompressor::class => GdAvifCompressorFactory::class,
            GdJpegCompressor::class => GdJpegCompressorFactory::class,
            GdPngCompressor::class => GdPngCompressorFactory::class,
            GdWebPCompressor::class => GdWebPCompressorFactory::class,
        ];
    }
}
