<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Exception;

/** A caller-owned stream could not be read. */
class CompressionStreamException extends \RuntimeException implements CompressionStreamExceptionInterface {}
