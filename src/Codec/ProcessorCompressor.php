<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Codec;

use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\Exception\CompressionConfigurationException;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressorInterface;
use Componenta\Image\Compressor\Internal\ProcessorAdapter;
use Componenta\Image\Compressor\Internal\ResultMetadata;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

/** Fixed-format compression using any implementation of the byte processing contract. */
final readonly class ProcessorCompressor implements ImageCompressorInterface
{
    private ProcessorAdapter $adapter;
    private string $extension;

    /** @throws CompressionConfigurationException */
    public function __construct(
        ImageProcessorInterface $processor,
        private ImageProcessingOptions $processing,
        string $extension,
        private ImageProcessingLimits $limits = new ImageProcessingLimits(),
    ) {
        if ($processing->allowedSourceMimeTypes !== [$processing->targetMimeType] || $processing->geometry !== null) {
            throw new CompressionConfigurationException('Compression requires one matching source format and no geometry operation.');
        }
        try {
            [, $this->extension] = ResultMetadata::validate($processing->targetMimeType, $extension);
        } catch (CompressionException $error) {
            throw new CompressionConfigurationException($error->getMessage(), previous: $error);
        }
        $this->adapter = new ProcessorAdapter($processor);
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $this->adapter->supports($mimeType, $this->processing->allowedSourceMimeTypes, $this->processing->targetMimeType);
    }

    #[\Override]
    public function compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage
    {
        if ($options?->quality !== null || $options?->compressionLevel !== null || $options?->avifSpeed !== null) {
            throw new CompressionException('Use engine-specific encodingOptions with a processor codec.');
        }
        $processing = $this->processing;
        if ($options?->encodingOptions !== null) {
            if ($options->encodingOptions->targetMimeType !== $processing->targetMimeType) {
                throw new CompressionException('Encoding options must match the codec target format.');
            }
            $processing = new ImageProcessingOptions($options->encodingOptions, $processing->allowedSourceMimeTypes);
        }
        return new CompressedImage(
            $this->adapter->process($source, $processing, $this->limits, $options->onlyIfSmaller ?? false),
            $processing->targetMimeType,
            $this->extension,
        );
    }
}
