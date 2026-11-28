<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Exception\CompressionConfigurationException;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;

test('invalid codec and resource configuration implements the domain contract', function (): void {
    foreach ([

        fn() => new GdJpegCompressor(defaultQuality: -1),
        fn() => new GdWebPCompressor(defaultQuality: 101),
        fn() => new GdAvifCompressor(defaultQuality: -1),
        fn() => new GdPngCompressor(defaultCompressionLevel: 10),
    ] as $operation) {
        try {
            $operation();
            $this->fail('Expected invalid configuration.');
        } catch (CompressionExceptionInterface $error) {
            expect($error)->toBeInstanceOf(CompressionConfigurationException::class);
            expect($error)->toBeInstanceOf(InvalidArgumentException::class);
            expect($error)->not->toBeInstanceOf(CompressionFileExceptionInterface::class);
            expect($error)->not->toBeInstanceOf(CompressionStreamExceptionInterface::class);
        }
    }
});

test('shared resource limits reject invalid configuration', function (): void {
    expect(fn() => new \Componenta\Image\Processing\ImageProcessingLimits(maxPixels: 0))->toThrow(InvalidArgumentException::class);
});
