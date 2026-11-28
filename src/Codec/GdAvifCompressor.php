<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Codec;

use Componenta\Image\Compressor\ImageCompressorInterface;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionConfigurationException;
use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\Internal\GdProcessor;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

final readonly class GdAvifCompressor implements ImageCompressorInterface
{
    private GdProcessor $processor;

    /** @var list<string> */
    private const array SUPPORTED = ['image/avif'];

    /** @throws CompressionConfigurationException */
    public function __construct(
        private int $defaultQuality = 80,
        private ImageProcessingLimits $limits = new ImageProcessingLimits(),
        ?ImageProcessorInterface $processor = null,
    ) {
        if ($defaultQuality < 0 || $defaultQuality > 100) {
            throw new CompressionConfigurationException(sprintf('Default quality must be between 0 and 100, %d given.', $defaultQuality));
        }
        $this->processor = new GdProcessor($processor);
    }

    /** @inheritDoc */
    #[\Override]
    public function compress(
        string|StreamInterface $source,
        ?ImageCompressionOptions $options = null,
    ): CompressedImage {
        if ($options?->compressionLevel !== null) {
            throw new CompressionException('Options are not supported by this image codec.');
        }
        $level = $options->quality ?? $this->defaultQuality;
        $content = $this->processor->process($source, self::SUPPORTED, 'image/avif', $level, $this->limits, avifSpeed: $options?->avifSpeed, onlyIfSmaller: $options->onlyIfSmaller ?? false, encodingOptions: $options?->encodingOptions);

        return new CompressedImage($content, 'image/avif', 'avif');
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $this->processor->supports($mimeType, self::SUPPORTED, 'image/avif');
    }
}
