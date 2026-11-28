<?php

declare(strict_types=1);

use Componenta\Detector\FinfoDetector;
use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileUnavailableException;
use Componenta\Image\Compressor\Exception\CompressionInvalidFileException;
use Componenta\Image\Compressor\Exception\CompressionFileReadException;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\Tests\Support\ImageFixtureEncoder;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\ImageCompressionLimits;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorInterface;
use Psr\Http\Message\StreamInterface;

function compressorFileFixture(string $bytes): string
{
    $path = tempnam(sys_get_temp_dir(), 'image-compress-');
    if ($path === false) {
        throw new RuntimeException('Unable to create temporary fixture.');
    }
    if (file_put_contents($path, $bytes) !== strlen($bytes)) {
        unlink($path);
        throw new RuntimeException('Unable to write temporary fixture.');
    }

    return $path;
}

function expectCompressorDomainFailure(callable $operation, ?string $message = null): void
{
    try {
        $operation();
    } catch (CompressionExceptionInterface $error) {
        expect($error)->not->toBeInstanceOf(CompressionFileExceptionInterface::class);
        expect($error)->not->toBeInstanceOf(CompressionStreamExceptionInterface::class);
        if ($message !== null) {
            expect($error->getMessage())->toContain($message);
        }

        return;
    }

    throw new LogicException('Expected a compression domain failure.');
}

test('file compression uses the same format detection, options and bytes as ordinary compression', function (): void {
    $image = imagecreatetruecolor(17, 13);
    imagefilledrectangle($image, 0, 0, 7, 12, imagecolorallocate($image, 80, 120, 200));
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagejpeg($image));
    $path = compressorFileFixture($source);
    try {
        $limits = new ImageCompressionLimits(maxInputBytes: strlen($source));
        $service = new ImageCompressor([new GdJpegCompressor(limits: $limits)], new FinfoDetector(), $limits);
        $options = new ImageCompressionOptions(quality: 92);
        $expected = $service->compress($source, $options);
        $actual = $service->compressFile($path, $options);
        expect($actual->content)->toBe($expected->content);
        expect($actual->mimeType)->toBe('image/jpeg');
        expect($actual->extension)->toBe('jpg');
        expect(file_get_contents($path))->toBe($source);
        $decoded = imagecreatefromstring($actual->content);
        expect($decoded)->toBeInstanceOf(GdImage::class);
        expect([imagesx($decoded), imagesy($decoded)])->toBe([17, 13]);
    } finally {
        unlink($path);
    }
});

test('file compression passes one exact bounded byte snapshot to detection and custom compression', function (int $size): void {
    $bytes = str_repeat('x', $size - 1) . "\0";
    $path = compressorFileFixture($bytes);
    try {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->once())->method('detectMimeType')->with($bytes)->willReturn(new MimeType('image/png'));
        $options = new ImageCompressionOptions(quality: 83);
        $codec = new class($bytes, $options) implements ImageCompressorInterface {
            public function __construct(private readonly string $expected, private readonly ImageCompressionOptions $options) {}

            public function supports(string $mimeType): bool { return $mimeType === 'image/png'; }

            public function compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage
            {
                if ($source !== $this->expected || $options !== $this->options) {
                    throw new LogicException('File compression changed the source or options.');
                }

                return new CompressedImage('result', 'image/png', 'png');
            }
        };
        $service = new ImageCompressor([$codec], $detector, new ImageCompressionLimits(maxInputBytes: $size));
        expect($service->compressFile($path, $options)->content)->toBe('result');
    } finally {
        unlink($path);
    }
})->with([1, 65535, 65536, 65537, 131072]);

test('file input limits are enforced before detection', function (): void {
    $path = compressorFileFixture(str_repeat('x', 65537));
    try {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->never())->method('detectMimeType');
        $service = new ImageCompressor([new GdJpegCompressor()], $detector, new ImageCompressionLimits(maxInputBytes: 65536));
        expectCompressorDomainFailure(fn() => $service->compressFile($path), 'input byte limit');
        expect(filesize($path))->toBe(65537);
    } finally {
        unlink($path);
    }
});

test('file compression rejects wrappers, malformed paths and non-files before detection', function (string $kind): void {
    $fixture = compressorFileFixture('bytes');
    try {
        $path = match ($kind) {
            'empty' => '',
            'null byte' => $fixture . "\0",
            'directory' => dirname($fixture),
            'missing' => $fixture . '.missing',
            'file wrapper' => 'file://' . $fixture,
            'php wrapper' => 'php://memory',
            'data wrapper' => 'data:text/plain,bytes',
            'data wrapper uppercase' => 'DATA://text/plain,bytes',
            'remote' => 'https://example.invalid/image.png',
        };
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->never())->method('detectMimeType');
        $service = new ImageCompressor([new GdJpegCompressor()], $detector);
        $handler = static function (): never {
            throw new LogicException('File errors must not escape to the application error handler.');
        };
        set_error_handler($handler);
        try {
            $expected = $kind === 'missing' ? CompressionFileUnavailableException::class : CompressionInvalidFileException::class;
            try {
                $service->compressFile($path);
                $this->fail('Expected file failure.');
            } catch (CompressionFileExceptionInterface $error) {
                expect($error)->toBeInstanceOf($expected);
                expect($error)->not->toBeInstanceOf(CompressionExceptionInterface::class);
                expect($error)->not->toBeInstanceOf(CompressionStreamExceptionInterface::class);
            }
            $installed = set_error_handler(static fn(): bool => true);
            restore_error_handler();
            expect($installed)->toBe($handler);
        } finally {
            restore_error_handler();
        }
    } finally {
        unlink($fixture);
    }
})->with(['empty', 'null byte', 'directory', 'missing', 'file wrapper', 'php wrapper', 'data wrapper', 'data wrapper uppercase', 'remote']);

test('file compression rejects a FIFO without blocking', function (): void {
    if (!function_exists('posix_mkfifo')) {
        $this->markTestSkipped('POSIX FIFOs are unavailable.');
    }
    $path = compressorFileFixture('');
    unlink($path);
    if (!posix_mkfifo($path, 0600)) {
        $this->markTestSkipped('Unable to create FIFO.');
    }
    try {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->never())->method('detectMimeType');
        $service = new ImageCompressor([new GdJpegCompressor()], $detector);
        expect(fn() => $service->compressFile($path))->toThrow(CompressionInvalidFileException::class, 'regular file');
    } finally {
        unlink($path);
    }
});

test('file compression accepts a symlink to a regular image and leaves the source unchanged', function (): void {
    if (PHP_OS_FAMILY === 'Windows' || !function_exists('symlink')) {
        $this->markTestSkipped('Symlinks are unavailable.');
    }
    $image = imagecreatetruecolor(3, 2);
    $bytes = ImageFixtureEncoder::capture(static fn(): bool => imagejpeg($image));
    $path = compressorFileFixture($bytes);
    $link = $path . '.link';
    try {
        if (!symlink($path, $link)) {
            $this->markTestSkipped('Unable to create symbolic link.');
        }
        $service = new ImageCompressor([new GdJpegCompressor()], new FinfoDetector());
        expect($service->compressFile($link)->content)->toBe($service->compress($bytes)->content);
        expect(file_get_contents($path))->toBe($bytes);
    } finally {
        if (is_link($link)) {
            unlink($link);
        }
        unlink($path);
    }
});

test('file compression enforces codec geometry and output limits', function (): void {
    $image = imagecreatetruecolor(3, 2);
    $path = compressorFileFixture(ImageFixtureEncoder::capture(static fn(): bool => imagejpeg($image)));
    try {
        foreach ([new ImageCompressionLimits(maxPixels: 5), new ImageCompressionLimits(maxOutputBytes: 1)] as $limits) {
            $service = new ImageCompressor([new GdJpegCompressor(limits: $limits)], new FinfoDetector(), $limits);
            expectCompressorDomainFailure(fn() => $service->compressFile($path));
        }
    } finally {
        unlink($path);
    }
});


test('an unreadable regular file has a file-read exception rather than a compression error', function (): void {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('POSIX file permissions required.');
    }
    $path = compressorFileFixture('bytes');
    try {
        chmod($path, 0000);
        clearstatcache(true, $path);
        if (is_readable($path)) {
            $this->markTestSkipped('The current user can read files regardless of mode.');
        }
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->never())->method('detectMimeType');
        $service = new ImageCompressor([new GdJpegCompressor()], $detector);
        try {
            $service->compressFile($path);
            $this->fail('Expected a file read failure.');
        } catch (CompressionFileReadException $error) {
            expect($error)->toBeInstanceOf(CompressionFileExceptionInterface::class);
            expect($error)->not->toBeInstanceOf(CompressionExceptionInterface::class);
            expect($error->getPrevious())->toBeInstanceOf(ErrorException::class);
        }
    } finally {
        chmod($path, 0600);
        unlink($path);
    }
});


test('compressFile respects the onlyIfSmaller policy and does not overwrite the source', function (): void {
    $image = imagecreatetruecolor(8, 8);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagejpeg($image, null, 10));
    $path = compressorFileFixture($source);
    try {
        $service = new ImageCompressor([new GdJpegCompressor()], new FinfoDetector());
        $options = new ImageCompressionOptions(quality: 100, onlyIfSmaller: true);
        $actual = $service->compressFile($path, $options);
        expect($actual->content)->toBe($service->compress($source, $options)->content);
        expect(strlen($actual->content))->toBeLessThanOrEqual(strlen($source));
        expect(file_get_contents($path))->toBe($source);
    } finally {
        unlink($path);
    }
});

test('file probes distinguish ordinary read failure from failed cleanup', function (string $mode): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Subprocess support required.');
    }
    $path = compressorFileFixture('bytes');
    try {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/fixtures/file-probe-cleanup.php', $path, $mode],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        expect(is_resource($process))->toBeTrue();
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException((string) $errors . (string) $output);
        }
        expect($output)->toBe("File probe cleanup verified.\n");
    } finally {
        unlink($path);
    }
})->with(['read-failure', 'close-only', 'dual-failure']);
