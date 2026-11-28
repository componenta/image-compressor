<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Processing\Exception\ImageProcessingExceptionInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;
use Componenta\Image\Processing\MimeTypeAliases;
use Psr\Http\Message\StreamInterface;

/** @internal Adapt source ownership and failure contracts without depending on a particular engine. */
final readonly class ProcessorAdapter
{
    public function __construct(private ImageProcessorInterface $processor) {}

    /** @param list<string> $allowed */
    public function supports(string $source, array $allowed, string $target): bool
    {
        $source = MimeTypeAliases::normalize($source);
        return in_array($source, $allowed, true) && $this->processor->supports($source, $target);
    }

    public function process(
        string|StreamInterface $source,
        ImageProcessingOptions $options,
        ImageProcessingLimits $limits,
        bool $onlyIfSmaller = false,
    ): string {
        $raw = SourceReader::read($source, $limits->maxInputBytes);
        try {
            $encoded = $this->processor->process($raw, $options, $limits);
        } catch (ImageProcessingExceptionInterface $error) {
            throw new CompressionException($error->getMessage(), previous: $error);
        }
        if ($encoded === '') {
            throw new CompressionException('Image processor returned empty content.');
        }
        if (strlen($encoded) > $limits->maxOutputBytes) {
            throw new CompressionException('Encoded image exceeds the output byte limit.');
        }
        return $onlyIfSmaller && strlen($encoded) >= strlen($raw) ? $raw : $encoded;
    }
}
