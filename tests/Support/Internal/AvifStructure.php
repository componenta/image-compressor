<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\Internal\AvifStructure as Shared;

/** Test-only adapter for existing low-level regression fixtures. */
final class AvifStructure
{
    public static function assertSupported(string $raw): void
    {
        try {
            Shared::assertSupported($raw);
        } catch (ImageProcessingException $error) {
            throw new CompressionException($error->getMessage(), previous: $error->getPrevious() ?? $error);
        }
    }
}
