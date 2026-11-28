<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor;

use Componenta\Image\Compressor\Contract\ImageCompressorInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamPositionRestoreExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Detector\DetectorException;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Internal\FileReader;
use Componenta\Image\Compressor\Internal\MimeAliases;
use Componenta\Image\Compressor\Internal\SourceReader;
use Psr\Http\Message\StreamInterface;

final class ImageCompressor
{
    /** @var list<ImageCompressorInterface> */
    private array $compressors = [];

    /**
     * @param iterable<ImageCompressorInterface> $compressors
     * @param ImageCompressionLimits $limits Byte limits for the orchestrator; configure each codec's own geometry and byte limits.
     */
    public function __construct(
        private readonly MimeTypeDetectorInterface $detector,
        iterable $compressors = [],
        private readonly ImageCompressionLimits $limits = new ImageCompressionLimits(),
    ) {
        foreach ($compressors as $compressor) {
            $this->addCompressor($compressor);
        }
    }

    public function addCompressor(ImageCompressorInterface $compressor): void
    {
        $this->compressors[] = $compressor;
    }

    /** @throws CompressionStreamPositionRestoreExceptionInterface */
    public function canCompress(string|StreamInterface $source): bool
    {
        // A capability probe must not consume a one-shot stream.
        if ($source instanceof StreamInterface) {
            try {
                if (!$source->isSeekable()) {
                    return false;
                }
            } catch (\RuntimeException) {
                return false;
            }
        }
        try {
            $source = SourceReader::read($source, $this->limits->maxInputBytes);
            $sourceMimeType = $this->detector->detectMimeType($source);
        } catch (CompressionStreamPositionRestoreExceptionInterface $error) {
            // A failed restoration is a broken ownership guarantee, not a negative capability.
            throw $error;
        } catch (DetectorException|CompressionExceptionInterface|CompressionStreamExceptionInterface) {
            return false;
        }

        if ($sourceMimeType === null || !$sourceMimeType->isImage()) {
            return false;
        }

        return $this->findCompressor($sourceMimeType->value) instanceof ImageCompressorInterface;
    }

    /**
     * @throws CompressionExceptionInterface
     * @throws CompressionStreamExceptionInterface
     */
    public function compress(
        string|StreamInterface $source,
        ?ImageCompressionOptions $options = null,
    ): CompressedImage {
        return $this->compressBytes(SourceReader::read($source, $this->limits->maxInputBytes), $options);
    }

    /**
     * Compress a caller-authorized local file without modifying it.
     * @throws CompressionExceptionInterface
     * @throws CompressionFileExceptionInterface
     */
    public function compressFile(string $path, ?ImageCompressionOptions $options = null): CompressedImage
    {
        return $this->compressBytes(FileReader::read($path, $this->limits->maxInputBytes), $options);
    }

    /** @throws CompressionExceptionInterface */
    private function compressBytes(string $source, ?ImageCompressionOptions $options): CompressedImage
    {
        try {
            $sourceMimeType = $this->detector->detectMimeType($source);
        } catch (DetectorException $error) {
            throw new CompressionException('Unable to detect source image MIME type.', previous: $error);
        }

        if ($sourceMimeType === null) {
            throw CompressionException::undetectableSourceType();
        }

        if (!$sourceMimeType->isImage()) {
            throw CompressionException::unsupportedSourceType($sourceMimeType->value);
        }

        $compressor = $this->findCompressor($sourceMimeType->value);

        if (!$compressor instanceof ImageCompressorInterface) {
            throw CompressionException::unsupportedSourceType($sourceMimeType->value);
        }

        $image = $compressor->compress($source, $options);
        if ($image->size > $this->limits->maxOutputBytes) {
            throw new CompressionException('Encoded image exceeds the output byte limit.');
        }
        if (MimeAliases::normalize($image->mimeType) !== MimeAliases::normalize($sourceMimeType->value)) {
            throw new CompressionException('Compressor returned an invalid or different image format.');
        }

        if ($options?->onlyIfSmaller === true && strlen($image->content) >= strlen($source)) {
            return new CompressedImage($source, $image->mimeType, $image->extension);
        }

        return $image;
    }

    private function findCompressor(string $sourceMimeType): ?ImageCompressorInterface
    {
        foreach ($this->compressors as $compressor) {
            if ($compressor->supports($sourceMimeType)) {
                return $compressor;
            }
        }

        return null;
    }
}
