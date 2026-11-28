<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Detector\FinfoDetector;
use Componenta\Detector\Exception\DetectorConfigurationException;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressionLimits;
use Componenta\Image\Compressor\Internal\DefaultCodecs;
use Psr\Container\ContainerExceptionInterface;

final readonly class ImageCompressorFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws InvalidContainerValueException
     * @throws DetectorConfigurationException
     */
    public function __invoke(ContainerValue $container): ImageCompressor
    {
        $detector = $container->find(MimeTypeDetectorInterface::class, type: MimeTypeDetectorInterface::class)
            ?? new FinfoDetector();
        $limits = $container->find(ImageCompressionLimits::class, type: ImageCompressionLimits::class)
            ?? new ImageCompressionLimits();

        return new ImageCompressor(
            compressors: DefaultCodecs::create($limits, $container),
            detector: $detector,
            limits: $limits,
        );
    }
}
