<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\Internal\ImageResultMetadata;

/** @internal Exposes the facade's error type for image metadata failures. */
final class ResultMetadata
{
    private function __construct() {}

    /**
     * @return array{string, string} Normalized MIME type and extension.
     * @throws CompressionException
     */
    public static function validate(string $mimeType, string $extension): array
    {
        try {
            return ImageResultMetadata::validate($mimeType, $extension);
        } catch (ImageProcessingException $error) {
            throw new CompressionException($error->getMessage());
        }
    }
}
