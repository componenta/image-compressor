<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Contract;

use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\CompressedImage;
use Psr\Http\Message\StreamInterface;

interface ImageCompressorInterface
{
    /**
     * Compress image content without changing its format.
     * The options are format-specific; unsupported options must be rejected.
     * If onlyIfSmaller is enabled, the original bytes may be returned.
     *
     * @throws CompressionExceptionInterface If compression fails
     * @throws CompressionStreamExceptionInterface If reading or restoring a source stream fails
     */
    public function compress(
        string|StreamInterface $source,
        ?ImageCompressionOptions $options = null,
    ): CompressedImage;

    /**
     * Whether this compressor can process the given source MIME type.
     */
    public function supports(string $mimeType): bool;
}
