<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Exception;

/** The path cannot be resolved or accessed; PHP does not always distinguish absence from denied access. */
final class CompressionFileUnavailableException extends \RuntimeException implements CompressionFileExceptionInterface {}
