<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionConfigurationException;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Gd\GdCodecOptions;
use Componenta\Image\Gd\GdProcessor as SharedProcessor;
use Componenta\Image\Processing\ImageEncodingValidator;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

use function class_exists;

/** @internal Connect the optional GD codecs to the package adapter. */
final readonly class GdProcessor
{
    private ?ProcessorAdapter $adapter;

    /**
     * @param list<string> $allowed
     * @throws CompressionConfigurationException
     */
    public function __construct(
        private array $allowed,
        private string $target,
        private int $defaultLevel,
        private ImageProcessingLimits $limits,
        ?ImageProcessorInterface $processor = null,
    ) {
        $error = ImageEncodingValidator::defaultError($target, $defaultLevel);
        if ($error !== null) {
            throw new CompressionConfigurationException($error);
        }

        $this->adapter = class_exists(GdCodecOptions::class)
            ? new ProcessorAdapter($processor ?? new SharedProcessor())
            : null;
    }

    public function supports(string $source): bool
    {
        return $this->adapter?->supports($source, $this->allowed, $this->target) === true;
    }

    /** @throws CompressionException */
    public function process(string|StreamInterface $source, ?ImageCompressionOptions $options): string
    {
        $error = ImageEncodingValidator::targetError(
            $this->target,
            $options?->quality,
            $options?->compressionLevel,
            $options?->avifSpeed,
        );
        if ($error !== null) {
            throw new CompressionException($error);
        }
        if ($this->adapter === null) {
            throw new CompressionException('GD image processor is not installed.');
        }

        $processing = GdCodecOptions::create(
            $this->allowed,
            $this->target,
            $options->quality ?? $options->compressionLevel ?? $this->defaultLevel,
            $options?->avifSpeed,
            $options?->encodingOptions,
        );
        if ($processing === null) {
            throw new CompressionException('Encoding options must match the codec target format.');
        }

        return $this->adapter->process($source, $processing, $this->limits, $options->onlyIfSmaller ?? false);
    }
}
