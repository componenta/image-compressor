<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Codec;

use Componenta\Image\Compressor\ImageCompressorInterface;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Compressor\Exception\CompressionConfigurationException;
use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\Internal\GdProcessor;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

final readonly class GdAvifCompressor implements ImageCompressorInterface
{
    private GdProcessor $processor;

    private const string TARGET = 'image/avif';

    /** @var list<string> */
    private const array SUPPORTED = [self::TARGET];

    /** @throws CompressionConfigurationException */
    public function __construct(
        int $defaultQuality = 80,
        ImageProcessingLimits $limits = new ImageProcessingLimits(),
        ?ImageProcessorInterface $processor = null,
    ) {
        $this->processor = new GdProcessor(self::SUPPORTED, self::TARGET, $defaultQuality, $limits, $processor);
    }

    /** @inheritDoc */
    #[\Override]
    public function compress(
        string|StreamInterface $source,
        ?ImageCompressionOptions $options = null,
    ): CompressedImage {
        $content = $this->processor->process($source, $options);

        return new CompressedImage($content, self::TARGET, 'avif');
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $this->processor->supports($mimeType);
    }
}
