<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\Exception\ImageProcessingExceptionInterface;
use Componenta\Image\Processing\ImageProcessorInterface;
use Componenta\Image\Gd\GdEncodingOptions;
use Componenta\Image\Gd\GdProcessor as SharedProcessor;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\MimeTypeAliases;
use Psr\Http\Message\StreamInterface;

/** @internal Adapts the compression contract to the shared byte processor. */
final readonly class GdProcessor
{
    private ?ImageProcessorInterface $processor;

    public function __construct(?ImageProcessorInterface $processor = null)
    {
        $this->processor = class_exists(GdEncodingOptions::class)
            ? ($processor ?? new SharedProcessor())
            : null;
    }

    /** @param list<string> $allowed */
    public function supports(string $source, array $allowed, string $target): bool
    {
        $source = MimeTypeAliases::normalize($source);
        return in_array($source, $allowed, true) && $this->processor?->supports($source, $target) === true;
    }

    /**
     * @param list<string> $allowed
     * @throws CompressionExceptionInterface
     * @throws CompressionStreamExceptionInterface
     */
    public function process(
        string|StreamInterface $source,
        array $allowed,
        string $target,
        int $quality,
        ImageProcessingLimits $limits,
        ?int $avifSpeed = null,
        bool $onlyIfSmaller = false,
    ): string {
        if ($this->processor === null) {
            throw new CompressionException('GD image processor is not installed.');
        }
        $raw = SourceReader::read($source, $limits->maxInputBytes);
        try {
            $encoded = $this->processor->process(
                $raw,
                new ImageProcessingOptions(
                    new GdEncodingOptions(
                        $target,
                        quality: $target === 'image/png' ? null : $quality,
                        compressionLevel: $target === 'image/png' ? $quality : null,
                        avifSpeed: $avifSpeed,
                    ),
                    $allowed,
                ),
                $limits,
            );
        } catch (ImageProcessingExceptionInterface $error) {
            throw new CompressionException($error->getMessage(), previous: $error);
        }

        return $onlyIfSmaller && strlen($encoded) >= strlen($raw) ? $raw : $encoded;
    }
}
