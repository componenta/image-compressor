<?php

declare(strict_types=1);

namespace Componenta\Stdlib {
    function fread($handle, int $length): string|false
    {
        return match ($_SERVER['argv'][2]) {
            'read-failure' => false,
            'dual-failure' => throw new \LogicException('Original read defect.'),
            default => \fread($handle, $length),
        };
    }

    function fclose($handle): bool
    {
        if (!\fclose($handle)) {
            throw new \LogicException('Fixture failed to close the real resource.');
        }
        if ($_SERVER['argv'][2] !== 'read-failure') {
            throw new \ErrorException('Simulated close failure.');
        }
        return true;
    }
}

namespace {
    require dirname(__DIR__, 2) . '/vendor/autoload.php';
    use Componenta\Detector\MimeType;
    use Componenta\Detector\MimeTypeDetectorInterface;
    use Psr\Http\Message\StreamInterface;
    use Componenta\Image\Compressor\ImageCompressor;
    use Componenta\Image\Compressor\Codec\GdJpegCompressor;
    use Componenta\Image\Compressor\Exception\CompressionFileCloseException;

    $detector = new class implements MimeTypeDetectorInterface {
        public function detectMimeType(string|StreamInterface $content): ?MimeType
        {
            throw new LogicException('Detection must not run after acquisition failure.');
        }
    };
    $service = new ImageCompressor([new GdJpegCompressor()], $detector);
    $path = $argv[1];
    $mode = $argv[2];
    try {
        $result = $service->canCompressFile($path);
        if ($mode !== 'read-failure' || $result !== false) {
            throw new LogicException('Failed cleanup must not become false.');
        }
    } catch (CompressionFileCloseException $error) {
        if ($mode === 'read-failure' || !$error->getPrevious() instanceof ErrorException
            || ($mode === 'dual-failure' ? !$error->readFailure instanceof LogicException : $error->readFailure !== null)) {
            throw new LogicException('Unexpected cleanup classification.', previous: $error);
        }
    }
    echo "File probe cleanup verified.\n";
}
