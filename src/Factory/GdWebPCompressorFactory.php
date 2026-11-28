<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Factory;

use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\ImageCompressionLimits;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;

final readonly class GdWebPCompressorFactory
{
    /** @throws ContainerExceptionInterface */
    public function __invoke(ContainerInterface $container): GdWebPCompressor
    {
        $limits = $container->has(ImageCompressionLimits::class)
            ? $container->get(ImageCompressionLimits::class)
            : new ImageCompressionLimits();

        return new GdWebPCompressor(limits: $limits);
    }
}
