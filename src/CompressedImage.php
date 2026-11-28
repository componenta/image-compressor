<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor;

use Componenta\Image\Compressor\Exception\CompressionException;

use Componenta\Detector\Ext;
use Componenta\Detector\MimeType;
use Componenta\Detector\MimeMap;
use Componenta\Image\Processing\MimeTypeAliases;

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
        $mime = MimeType::tryCreate($mimeType);
        $ext = Ext::tryCreate($extension);
        if ($content === '' || $mime === null || !$mime->isImage()
            || str_contains($mimeType, ';') || !$mime->parameters->isEmpty() || $ext === null || str_starts_with($extension, '.')) {
            throw new CompressionException('Invalid image result metadata or empty content.');
        }
        $extensions = MimeMap::getDefaultMap()[MimeTypeAliases::normalize($mime->value)] ?? [];
        if ($extensions !== [] && !in_array($ext->value, $extensions, true)) {
            throw new CompressionException('Image result extension does not match its MIME type.');
        }
        $this->mimeType = $mime->value;
        $this->extension = $ext->value;
    }

    public int $size {
        get => strlen($this->content);
    }
}
