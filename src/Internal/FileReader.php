<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileReadException;
use Componenta\Image\Compressor\Exception\CompressionFileCloseException;
use Componenta\Image\Compressor\Exception\CompressionFileUnavailableException;
use Componenta\Image\Compressor\Exception\CompressionInvalidFileException;
use Componenta\Stdlib\Exception\FileExceptionInterface as ReaderExceptionInterface;
use Componenta\Stdlib\Exception\FileReadException;
use Componenta\Stdlib\Exception\FileCloseException;
use Componenta\Stdlib\Exception\FileSizeLimitException;
use Componenta\Stdlib\Exception\FileUnavailableException;
use Componenta\Stdlib\Exception\InvalidFileException;
use Componenta\Stdlib\FileReader as LocalFileReader;

/** @internal Adapts shared file acquisition failures to the image processing contract. */
final class FileReader
{
    /**
     * @throws CompressionFileExceptionInterface
     * @throws CompressionException If the input byte limit is exceeded.
     */
    public static function read(string $path, int $maxBytes): string
    {
        try {
            return LocalFileReader::read($path, $maxBytes);
        } catch (FileSizeLimitException $error) {
            throw new CompressionException('Image source exceeds the input byte limit.', previous: $error);
        } catch (InvalidFileException $error) {
            throw new CompressionInvalidFileException($error->getMessage(), previous: $error);
        } catch (FileUnavailableException $error) {
            throw new CompressionFileUnavailableException($error->getMessage(), previous: $error->getPrevious() ?? $error);
        } catch (FileCloseException $error) {
            throw new CompressionFileCloseException(
                $error->getMessage(),
                previous: $error->getPrevious() ?? $error,
                readFailure: $error->readFailure,
            );
        } catch (FileReadException $error) {
            throw new CompressionFileReadException(
                $error->getMessage(),
                previous: $error->getPrevious() ?? $error,
                readFailure: $error->readFailure,
            );
        } catch (ReaderExceptionInterface $error) {
            throw new CompressionFileReadException($error->getMessage(), previous: $error);
        }
    }
}
