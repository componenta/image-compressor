<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\Exception\CompressionConfigurationException;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\ImageCompressionOptions;

test('invalid codec defaults preserve configuration exceptions and messages', function (): void {
    $below = 'Default quality must be between 0 and 100, -1 given.';
    foreach ([
        [fn() => new GdJpegCompressor(defaultQuality: -1), $below],
        [fn() => new GdWebPCompressor(defaultQuality: 101), 'Default quality must be between 0 and 100, 101 given.'],
        [fn() => new GdAvifCompressor(defaultQuality: -1), $below],
        [fn() => new GdPngCompressor(defaultCompressionLevel: 10), 'PNG compression level must be between 0 and 9.'],
    ] as [$operation, $message]) {
        try {
            $operation();
            $this->fail('Expected invalid configuration.');
        } catch (CompressionExceptionInterface $error) {
            expect($error)->toBeInstanceOf(CompressionConfigurationException::class);
            expect($error->getMessage())->toBe($message);
            expect($error)->toBeInstanceOf(InvalidArgumentException::class);
            expect($error)->not->toBeInstanceOf(CompressionFileExceptionInterface::class);
            expect($error)->not->toBeInstanceOf(CompressionStreamExceptionInterface::class);
        }
    }
});

test('built-in codecs reject unsupported settings before reading the image', function (): void {
    $png = 'PNG supports compressionLevel, not quality or avifSpeed.';
    $unsupported = 'Options are not supported by this image codec.';
    $level = new ImageCompressionOptions(compressionLevel: 0);
    $speed = new ImageCompressionOptions(avifSpeed: 0);

    foreach ([
        [new GdJpegCompressor(), $level, $unsupported],
        [new GdJpegCompressor(), $speed, $unsupported],
        [new GdWebPCompressor(), $level, $unsupported],
        [new GdWebPCompressor(), $speed, $unsupported],
        [new GdPngCompressor(), new ImageCompressionOptions(quality: 0), $png],
        [new GdPngCompressor(), $speed, $png],
        [new GdAvifCompressor(), $level, $unsupported],
    ] as [$codec, $options, $message]) {
        expect(fn() => $codec->compress('invalid image', $options))->toThrow(CompressionException::class, $message);
    }
});

test('shared resource limits reject invalid configuration', function (): void {
    expect(fn() => new \Componenta\Image\Processing\ImageProcessingLimits(maxPixels: 0))->toThrow(InvalidArgumentException::class);
});
