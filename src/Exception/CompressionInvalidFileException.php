<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Exception;

/** The supplied path or resolved file type is invalid. */
final class CompressionInvalidFileException extends \RuntimeException implements CompressionFileExceptionInterface {}
