<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor;

use Componenta\Image\Compressor\Exception\CompressionException;

use Componenta\Image\Compressor\Internal\ResultMetadata;

/** Image bytes with validated, normalized format metadata. */
final class CompressedImage
{
    public readonly string $mimeType;
    public readonly string $extension;

    /** @throws CompressionException */
    public function __construct(
        public readonly string $content,
        string $mimeType,
        string $extension,
    ) {
        if ($content === '') {
            throw new CompressionException('Invalid image result metadata or empty content.');
        }
        [$this->mimeType, $this->extension] = ResultMetadata::validate($mimeType, $extension);
    }

    public int $size {
        get => strlen($this->content);
    }
}
