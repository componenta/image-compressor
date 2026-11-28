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

final readonly class GdPngCompressor implements ImageCompressorInterface
{
    private GdProcessor $processor;

    /** @var list<string> */
    private const array SUPPORTED = ['image/png'];

    /** @throws CompressionConfigurationException */
    public function __construct(
        private int $defaultCompressionLevel = 6,
        private ImageProcessingLimits $limits = new ImageProcessingLimits(),
        ?ImageProcessorInterface $processor = null,
    ) {
        if ($defaultCompressionLevel < 0 || $defaultCompressionLevel > 9) {
            throw new CompressionConfigurationException('PNG compression level must be between 0 and 9.');
        }
        $this->processor = new GdProcessor($processor);
    }

    /** @inheritDoc */
    #[\Override]
    public function compress(
        string|StreamInterface $source,
        ?ImageCompressionOptions $options = null,
    ): CompressedImage {
        if ($options?->quality !== null || $options?->avifSpeed !== null) {
            throw new CompressionException('PNG supports compressionLevel, not quality or avifSpeed.');
        }
        $level = $options->compressionLevel ?? $this->defaultCompressionLevel;
        $content = $this->processor->process($source, self::SUPPORTED, 'image/png', $level, $this->limits, avifSpeed: null, onlyIfSmaller: $options->onlyIfSmaller ?? false, encodingOptions: $options?->encodingOptions);

        return new CompressedImage($content, 'image/png', 'png');
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $this->processor->supports($mimeType, self::SUPPORTED, 'image/png');
    }
}
