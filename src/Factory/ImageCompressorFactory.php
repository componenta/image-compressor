<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Factory;

use Componenta\Detector\FinfoDetector;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressionLimits;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;

final readonly class ImageCompressorFactory
{
    /** @throws ContainerExceptionInterface */
    public function __invoke(ContainerInterface $container): ImageCompressor
    {
        $detector = $container->has(MimeTypeDetectorInterface::class)
            ? $container->get(MimeTypeDetectorInterface::class)
            : new FinfoDetector();
        $limits = $container->has(ImageCompressionLimits::class)
            ? $container->get(ImageCompressionLimits::class)
            : new ImageCompressionLimits();

        return new ImageCompressor(
            detector: $detector,
            compressors: [
                $container->has(GdJpegCompressor::class) ? $container->get(GdJpegCompressor::class) : new GdJpegCompressor(limits: $limits),
                $container->has(GdPngCompressor::class) ? $container->get(GdPngCompressor::class) : new GdPngCompressor(limits: $limits),
                $container->has(GdWebPCompressor::class) ? $container->get(GdWebPCompressor::class) : new GdWebPCompressor(limits: $limits),
                $container->has(GdAvifCompressor::class) ? $container->get(GdAvifCompressor::class) : new GdAvifCompressor(limits: $limits),
            ],
            limits: $limits,
        );
    }
}
