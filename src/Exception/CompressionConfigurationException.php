<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Exception;

/** Invalid compressor configuration. */
final class CompressionConfigurationException extends \InvalidArgumentException implements CompressionExceptionInterface {}
