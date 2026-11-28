<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Exception;

/** A stream position could not be restored; the caller must not reuse it blindly. */
interface CompressionStreamPositionRestoreExceptionInterface extends CompressionStreamExceptionInterface
{
    /** Original read failure, if the read also failed. */
    public ?\Throwable $readFailure { get; }
}
