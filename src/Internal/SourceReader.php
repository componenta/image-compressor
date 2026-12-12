<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamException;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamPositionRestoreException;
use Componenta\Image\Processing\Internal\ImageSourceAdapter;
use Throwable;

/** @internal */
final class SourceReader extends ImageSourceAdapter
{
    protected static function isFacadeFailure(Throwable $error): bool
    {
        return $error instanceof CompressionExceptionInterface || $error instanceof CompressionStreamExceptionInterface;
    }

    protected static function inputFailure(string $message, ?Throwable $previous): CompressionException
    {
        return new CompressionException($message, previous: $previous);
    }

    protected static function streamFailure(string $message, Throwable $previous): CompressionStreamException
    {
        return new CompressionStreamException($message, previous: $previous);
    }

    protected static function restorationFailure(
        Throwable $previous,
        ?Throwable $readFailure,
    ): CompressionStreamPositionRestoreException {
        return new CompressionStreamPositionRestoreException($previous, $readFailure);
    }
}
