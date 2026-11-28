<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Exception;

/** Opening, reading or closing a regular image file failed. */
final class CompressionFileReadException extends \RuntimeException implements CompressionFileExceptionInterface {}
