<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamException;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamPositionRestoreException;
use Componenta\Image\Processing\Internal\ImageSourceReader;
use Componenta\Stdlib\Exception\StreamExceptionInterface as ReaderExceptionInterface;
use Componenta\Stdlib\Exception\StreamPositionRestoreException as ReaderRestoreException;
use Componenta\Stdlib\Exception\StreamSizeLimitException;
use Componenta\Stdlib\StreamReadMode;
use Psr\Http\Message\StreamInterface;

/** @internal Translates shared stream acquisition failures to the image processing contract. */
final class SourceReader
{
    /**
     * @throws CompressionExceptionInterface
     * @throws CompressionStreamExceptionInterface
     */
    public static function read(
        string|StreamInterface $source,
        int $maxBytes,
        StreamReadMode $mode = StreamReadMode::Auto,
    ): string
    {
        try {
            return ImageSourceReader::read($source, $maxBytes, $mode);
        } catch (ReaderExceptionInterface|\RuntimeException $error) {
            throw self::translate($error, is_string($source));
        }
    }

    private static function translate(\Throwable $error, bool $stringSource = false): \Throwable
    {
        if ($error instanceof ReaderRestoreException) {
            return new CompressionStreamPositionRestoreException(
                $error->getPrevious() ?? $error,
                $error->readFailure === null ? null : self::translate($error->readFailure),
            );
        }
        if ($error instanceof StreamSizeLimitException) {
            return new CompressionException(
                'Image source exceeds the input byte limit.',
                previous: $stringSource ? null : $error,
            );
        }
        if ($error instanceof ReaderExceptionInterface) {
            $previous = $error->getPrevious();
            if ($previous instanceof CompressionExceptionInterface || $previous instanceof CompressionStreamExceptionInterface) {
                return $previous;
            }
            return new CompressionStreamException($error->getMessage(), previous: $previous ?? $error);
        }
        if ($error instanceof \RuntimeException
            && !$error instanceof CompressionExceptionInterface
            && !$error instanceof CompressionStreamExceptionInterface) {
            return new CompressionStreamException('Unable to read image source.', previous: $error);
        }
        return $error;
    }
}
