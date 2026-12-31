<?php

declare(strict_types=1);

use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionFileReadException;
use Componenta\Image\Compressor\Exception\CompressionStreamPositionRestoreException;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorInterface;
use Componenta\Image\Gd\GdEncodingOptions;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;
use Componenta\Mime\MimeType;

test('built-in compressors preserve the source format and select their respective defaults', function (
    string $codecClass,
    string $mime,
    string $extension,
    ?int $quality,
    ?int $level,
): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('supports')->willReturn(true);
    $processing = null;
    $processor->method('process')->willReturnCallback(static function (
        string $bytes,
        ImageProcessingOptions $options,
    ) use (&$processing): string {
        $processing = $options;

        return 'encoded';
    });
    $codec = new $codecClass(processor: $processor);

    $result = $codec->compress('original');

    expect($codec->supports($mime))->toBeTrue()
        ->and($codec->supports('image/gif'))->toBeFalse()
        ->and($result->content)->toBe('encoded')
        ->and($result->mimeType)->toBe($mime)
        ->and($result->extension)->toBe($extension)
        ->and($processing->allowedSourceMimeTypes)->toBe([$mime])
        ->and($processing->encodingOptions)->toBeInstanceOf(GdEncodingOptions::class)
        ->and($processing->encodingOptions->quality)->toBe($quality)
        ->and($processing->encodingOptions->compressionLevel)->toBe($level);
})->with([
    'JPEG' => [GdJpegCompressor::class, 'image/jpeg', 'jpg', 82, null],
    'PNG' => [GdPngCompressor::class, 'image/png', 'png', null, 6],
    'WebP' => [GdWebPCompressor::class, 'image/webp', 'webp', 80, null],
    'AVIF' => [GdAvifCompressor::class, 'image/avif', 'avif', 80, null],
]);

test('the facade applies the output byte limit even when a custom compressor accepts more', function (): void {
    $codec = $this->createStub(ImageCompressorInterface::class);
    $codec->method('supports')->willReturn(true);
    $codec->method('compress')->willReturn(new CompressedImage('12345', 'image/jpeg', 'jpg'));
    $detector = $this->createStub(MimeTypeDetectorInterface::class);
    $detector->method('detectMimeType')->willReturn(new MimeType('image/jpeg'));
    $exact = new ImageCompressor([$codec], $detector, new ImageProcessingLimits(maxOutputBytes: 5));
    $small = new ImageCompressor([$codec], $detector, new ImageProcessingLimits(maxOutputBytes: 4));

    expect($exact->compress('source')->content)->toBe('12345')
        ->and(fn () => $small->compress('source'))->toThrow(CompressionException::class, 'output byte limit');
});

test('onlyIfSmaller keeps original bytes on a tie after custom compression', function (): void {
    $codec = $this->createStub(ImageCompressorInterface::class);
    $codec->method('supports')->willReturn(true);
    $codec->method('compress')->willReturn(new CompressedImage('change', 'image/jpeg', 'jpg'));
    $detector = $this->createStub(MimeTypeDetectorInterface::class);
    $detector->method('detectMimeType')->willReturn(new MimeType('image/jpeg'));
    $compressor = new ImageCompressor([$codec], $detector);

    set_error_handler(static function (int $level, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $level, $file, $line);
    });
    try {
        $unconditional = $compressor->compress('source');
    } finally {
        restore_error_handler();
    }

    expect($compressor->compress('source', new ImageCompressionOptions(onlyIfSmaller: true))->content)->toBe('source')
        ->and($unconditional->content)->toBe('change');
});

test('a direct GD compressor rejects encoding options for a different format before invoking the engine', function (): void {
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->never())->method('process');
    $codec = new GdJpegCompressor(processor: $processor);
    $options = new ImageCompressionOptions(encodingOptions: new GdEncodingOptions('image/png'));

    expect(fn () => $codec->compress('source', $options))
        ->toThrow(CompressionException::class, 'Encoding options must match the codec target format.');
});

test('direct codecs report unavailability when the optional GD package is absent', function (): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Process execution is unavailable.');
    }
    $processing = dirname((new ReflectionClass(ImageProcessingLimits::class))->getFileName());
    $process = proc_open(
        [PHP_BINARY, __DIR__ . '/fixtures/no-optional-gd.php', $processing],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    expect(is_resource($process))->toBeTrue();
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    expect(proc_close($process))->toBe(0)
        ->and(trim($stdout))->toBe('ok')
        ->and($stderr)->toBe('');
});

test('file errors preserve the close cause and a previous read failure', function (): void {
    $default = new CompressionFileReadException();
    $closeFailure = new RuntimeException('close failed');
    $readFailure = new RuntimeException('read failed');
    $error = new CompressionFileReadException('File operation failed.', 7, $closeFailure, $readFailure);

    expect($default->getMessage())->toBe('')
        ->and($default->getCode())->toBe(0)
        ->and($error->getMessage())->toBe('File operation failed.')
        ->and($error->getCode())->toBe(7)
        ->and($error->getPrevious())->toBe($closeFailure)
        ->and($error->readFailure)->toBe($readFailure);
});

test('stream restoration errors distinguish seek failure alone from both operations failing', function (): void {
    $seek = new RuntimeException('seek failed');
    $read = new RuntimeException('read failed');
    $onlySeek = new CompressionStreamPositionRestoreException($seek);
    $both = new CompressionStreamPositionRestoreException($seek, $read);

    expect($onlySeek->getMessage())->toBe('Unable to restore image source position.')
        ->and($onlySeek->getPrevious())->toBe($seek)
        ->and($onlySeek->readFailure)->toBeNull()
        ->and($both->getMessage())->toBe('Unable to read image source and restore its original position.')
        ->and($both->getPrevious())->toBe($seek)
        ->and($both->readFailure)->toBe($read);
});

test('quality diagnostics include the rejected compression setting', function (): void {
    expect(CompressionException::invalidQuality(101)->getMessage())
        ->toBe('Image quality must be between 0 and 100, 101 given.');
});
