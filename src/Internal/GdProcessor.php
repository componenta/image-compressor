<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Gd\GdCodecOptions;
use Componenta\Image\Gd\GdProcessor as SharedProcessor;
use Componenta\Image\Processing\ImageEncodingOptionsInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

/** @internal Connect the optional GD codecs to the package adapter. */
final readonly class GdProcessor
{
    private ?ProcessorAdapter $adapter;

    public function __construct(?ImageProcessorInterface $processor = null)
    {
        $this->adapter = class_exists(GdCodecOptions::class)
            ? new ProcessorAdapter($processor ?? new SharedProcessor())
            : null;
    }

    /** @param list<string> $allowed */
    public function supports(string $source, array $allowed, string $target): bool
    {
        return $this->adapter?->supports($source, $allowed, $target) === true;
    }

    /** @param list<string> $allowed */
    public function process(
        string|StreamInterface $source,
        array $allowed,
        string $target,
        int $quality,
        ImageProcessingLimits $limits,
        ?int $avifSpeed = null,
        bool $onlyIfSmaller = false,
        ?ImageEncodingOptionsInterface $encodingOptions = null,
    ): string {
        if ($this->adapter === null) {
            throw new CompressionException('GD image processor is not installed.');
        }
        $options = GdCodecOptions::create($allowed, $target, $quality, $avifSpeed, $encodingOptions);
        if ($options === null) {
            throw new CompressionException('Encoding options must match the codec target format.');
        }
        return $this->adapter->process($source, $options, $limits, $onlyIfSmaller);
    }
}
