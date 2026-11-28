<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\ImageCompressionLimits;
use Psr\Container\ContainerExceptionInterface;

final readonly class GdAvifCompressorFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws InvalidContainerValueException
     */
    public function __invoke(ContainerValue $container): GdAvifCompressor
    {
        $limits = $container->find(ImageCompressionLimits::class, type: ImageCompressionLimits::class)
            ?? new ImageCompressionLimits();

        return new GdAvifCompressor(limits: $limits);
    }
}
