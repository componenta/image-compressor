<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Factory;

use Componenta\Detector\FinfoDetector;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressionLimits;
use Componenta\Image\Compressor\Internal\DefaultCodecs;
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
            compressors: DefaultCodecs::create($limits, $container),
            detector: $detector,
            limits: $limits,
        );
    }
}
