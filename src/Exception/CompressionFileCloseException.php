<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Exception;

/** The reader-owned file handle could not be closed. */
final class CompressionFileCloseException extends CompressionFileReadException {}
