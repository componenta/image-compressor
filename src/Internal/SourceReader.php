<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamException;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamPositionRestoreException;
use Psr\Http\Message\StreamInterface;

/** @internal */
final class SourceReader
{
    /**
     * @throws CompressionExceptionInterface
     * @throws CompressionStreamExceptionInterface
     */
    public static function read(string|StreamInterface $source, int $maxBytes): string
    {
        if (is_string($source)) {
            self::assertSize($source, $maxBytes);

            return $source;
        }

        $position = null;
        $failure = null;
        try {
            if (!$source->isReadable()) {
                throw new CompressionStreamException('Image source is not readable.');
            }
            if ($source->isSeekable()) {
                $position = $source->tell();
                $source->rewind();
            }

            $bytes = '';
            $remaining = $maxBytes;
            $madeProgress = true;
            while (!$source->eof()) {
                if (!$madeProgress) {
                    throw new CompressionStreamException('Image source made no progress before EOF.');
                }
                $length = $remaining === 0 ? 1 : min(65536, $remaining);
                $chunk = $source->read($length);
                $count = strlen($chunk);
                if ($count > $remaining) {
                    throw new CompressionException('Image source exceeds the input byte limit.');
                }
                if ($count > $length) {
                    throw new CompressionStreamException('Image stream returned more bytes than requested.');
                }
                $madeProgress = $count !== 0;
                $bytes .= $chunk;
                $remaining -= $count;
            }

            return $bytes;
        } catch (\Throwable $error) {
            $failure = $error instanceof \RuntimeException
                && !$error instanceof CompressionExceptionInterface && !$error instanceof CompressionStreamExceptionInterface
                ? new CompressionStreamException('Unable to read image source.', previous: $error)
                : $error;
            throw $failure;
        } finally {
            if ($position !== null) {
                try {
                    $source->seek($position);
                } catch (\Throwable $error) {
                    throw new CompressionStreamPositionRestoreException($error, $failure);
                }
            }
        }
    }

    /** @throws CompressionException */
    private static function assertSize(string $source, int $maxBytes): void
    {
        if (strlen($source) > $maxBytes) {
            throw new CompressionException('Image source exceeds the input byte limit.');
        }
    }
}
