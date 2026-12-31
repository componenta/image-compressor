<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor;

use Componenta\Image\Processing\ImageProcessingLimits;

use Componenta\Image\Compressor\Exception\CompressionStreamPositionRestoreExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileCloseException;
use Componenta\Stdlib\StreamReadMode;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Detector\Exception\DetectorExceptionInterface;
use Componenta\Detector\FinfoDetector;
use Componenta\Mime\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Internal\DefaultCodecs;
use Componenta\Image\Compressor\Internal\FileReader;
use Componenta\Image\Processing\MimeTypeAliases as MimeAliases;
use Componenta\Image\Compressor\Internal\SourceReader;
use Psr\Http\Message\StreamInterface;

use function str_contains;
use function strlen;

final class ImageCompressor
{
    /** @var list<ImageCompressorInterface> */
    private array $compressors = [];

    /**
     * @param iterable<ImageCompressorInterface> $compressors
     * @param ImageProcessingLimits $limits Byte limits for the orchestrator; configure each codec's own geometry and byte limits.
     */
    public function __construct(
        iterable $compressors = [],
        private readonly MimeTypeDetectorInterface $detector = new FinfoDetector(),
        private readonly ImageProcessingLimits $limits = new ImageProcessingLimits(),
    ) {
        foreach ($compressors as $compressor) {
            $this->addCompressor($compressor);
        }
    }

    /**
     * Create an instance with all available built-in compressors.
     */
    public static function createDefault(
        MimeTypeDetectorInterface $detector = new FinfoDetector(),
        ImageProcessingLimits $limits = new ImageProcessingLimits(),
    ): self {
        return new self(DefaultCodecs::create($limits), $detector, $limits);
    }

    public function addCompressor(ImageCompressorInterface $compressor): void
    {
        $this->compressors[] = $compressor;
    }

    /** Check a source MIME type without reading image data. */
    public function canCompressFormat(string $mimeType): bool
    {
        if ($this->compressors === [] || str_contains($mimeType, ';')) {
            return false;
        }

        $mime = MimeType::tryCreate($mimeType);

        return $mime !== null && $this->findCompressor($mime) !== null;
    }

    /** @throws CompressionStreamPositionRestoreExceptionInterface */
    public function canCompress(string|StreamInterface $source): bool
    {
        if ($this->compressors === []) {
            return false;
        }

        // The same seekability decision must govern the actual read.
        // PreservePosition rejects a one-shot stream before consuming it.
        try {
            $source = SourceReader::read($source, $this->limits->maxInputBytes, StreamReadMode::PreservePosition);
        } catch (CompressionStreamPositionRestoreExceptionInterface $error) {
            // A failed restoration is a broken ownership guarantee, not a negative capability.
            throw $error;
        } catch (CompressionExceptionInterface|CompressionStreamExceptionInterface) {
            return false;
        }

        return $this->canCompressBytes($source);
    }

    /**
     * Check a caller-authorized local file without compressing it.
     * @throws CompressionFileCloseException If closing the owned file fails.
     */
    public function canCompressFile(string $path): bool
    {
        if ($this->compressors === []) {
            return false;
        }

        try {
            $source = FileReader::read($path, $this->limits->maxInputBytes);
        } catch (CompressionFileCloseException $error) {
            throw $error;
        } catch (CompressionFileExceptionInterface|CompressionException) {
            return false;
        }

        return $this->canCompressBytes($source);
    }

    private function canCompressBytes(string $source): bool
    {
        try {
            $mime = $this->detector->detectMimeType($source);
        } catch (DetectorExceptionInterface) {
            return false;
        }

        return $mime !== null && $this->findCompressor($mime) !== null;
    }

    /**
     * @throws CompressionExceptionInterface
     * @throws CompressionStreamExceptionInterface
     */
    public function compress(
        string|StreamInterface $source,
        ?ImageCompressionOptions $options = null,
    ): CompressedImage {
        $this->requireRegisteredCompressor();
        return $this->compressBytes(SourceReader::read($source, $this->limits->maxInputBytes), $options);
    }

    /**
     * Compress a caller-authorized local file without modifying it.
     * @throws CompressionExceptionInterface
     * @throws CompressionFileExceptionInterface
     */
    public function compressFile(string $path, ?ImageCompressionOptions $options = null): CompressedImage
    {
        $this->requireRegisteredCompressor();
        return $this->compressBytes(FileReader::read($path, $this->limits->maxInputBytes), $options);
    }

    private function requireRegisteredCompressor(): void
    {
        if ($this->compressors === []) {
            throw new CompressionException('No image compressors are registered.');
        }
    }

    /** @throws CompressionExceptionInterface */
    private function compressBytes(string $source, ?ImageCompressionOptions $options): CompressedImage
    {
        $sourceMimeType = $this->detectSourceMimeType($source);
        $compressor = $this->findCompressor($sourceMimeType);

        if (!$compressor instanceof ImageCompressorInterface) {
            throw CompressionException::unsupportedSourceType($sourceMimeType->value);
        }

        if ($options?->encodingOptions !== null
            && $options->encodingOptions->targetMimeType !== MimeAliases::normalize($sourceMimeType->value)) {
            throw new CompressionException('Encoding options must match the source image format.');
        }

        $image = $compressor->compress($source, $options);
        $encodedSize = $image->size;
        if ($encodedSize > $this->limits->maxOutputBytes) {
            throw new CompressionException('Encoded image exceeds the output byte limit.');
        }
        if (MimeAliases::normalize($image->mimeType) !== MimeAliases::normalize($sourceMimeType->value)) {
            throw new CompressionException('Compressor returned an invalid or different image format.');
        }

        if ($options?->onlyIfSmaller === true && $encodedSize >= strlen($source)) {
            return new CompressedImage($source, $image->mimeType, $image->extension);
        }

        return $image;
    }

    /** @throws CompressionException */
    private function detectSourceMimeType(string $source): MimeType
    {
        try {
            $mime = $this->detector->detectMimeType($source);
        } catch (DetectorExceptionInterface $error) {
            throw new CompressionException('Unable to detect source image MIME type.', previous: $error);
        }

        return $mime ?? throw CompressionException::undetectableSourceType();
    }

    private function findCompressor(MimeType $sourceMimeType): ?ImageCompressorInterface
    {
        if (!$sourceMimeType->isImage()) {
            return null;
        }

        foreach ($this->compressors as $compressor) {
            if ($compressor->supports($sourceMimeType->value)) {
                return $compressor;
            }
        }

        return null;
    }
}
