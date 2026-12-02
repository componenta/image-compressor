<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Processing\ImageProcessingLimits;
use Psr\Container\ContainerExceptionInterface;

final readonly class GdJpegCompressorFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws InvalidContainerValueException
     */
    public function __invoke(ContainerValue $container): GdJpegCompressor
    {
        $limits = $container->has(ImageProcessingLimits::class)
            ? $container->get(ImageProcessingLimits::class, ImageProcessingLimits::class)
            : new ImageProcessingLimits();

        return new GdJpegCompressor(limits: $limits);
    }
}
