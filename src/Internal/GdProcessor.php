<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\ImageCompressionLimits;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\GdEncodingOptions;
use Componenta\Image\Processing\GdProcessor as SharedProcessor;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\MimeTypeAliases;
use Psr\Http\Message\StreamInterface;

/** @internal Adapts the compression contract to the shared byte processor. */
final class GdProcessor
{
    private function __construct() {}

    /** @param list<string> $allowed */
    public static function supports(string $source, array $allowed, string $target): bool
    {
        $source = MimeTypeAliases::normalize($source);
        return in_array($source, $allowed, true) && (new SharedProcessor())->supports($source, $target);
    }

    /**
     * @param list<string> $allowed
     * @throws CompressionExceptionInterface
     * @throws CompressionStreamExceptionInterface
     */
    public static function process(
        string|StreamInterface $source,
        array $allowed,
        string $target,
        int $quality,
        ImageCompressionLimits $limits,
        ?int $avifSpeed = null,
        bool $onlyIfSmaller = false,
    ): string {
        $raw = SourceReader::read($source, $limits->maxInputBytes);
        try {
            $encoded = (new SharedProcessor())->process(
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
                new ImageProcessingLimits(
                    $limits->maxInputBytes,
                    $limits->maxPixels,
                    $limits->maxWidth,
                    $limits->maxHeight,
                    $limits->maxOutputBytes,
                ),
            );
        } catch (ImageProcessingException $error) {
            throw new CompressionException($error->getMessage(), previous: $error->getPrevious() ?? $error);
        }

        return $onlyIfSmaller && strlen($encoded) >= strlen($raw) ? $raw : $encoded;
    }
}
