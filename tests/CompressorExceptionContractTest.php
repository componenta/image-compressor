<?php

declare(strict_types=1);

use Componenta\Image\CompressionConfigurationException;
use Componenta\Image\CompressionExceptionInterface;
use Componenta\Image\CompressionFileExceptionInterface;
use Componenta\Image\CompressionStreamExceptionInterface;
use Componenta\Image\GdAvifCompressor;
use Componenta\Image\GdJpegCompressor;
use Componenta\Image\GdPngCompressor;
use Componenta\Image\GdWebPCompressor;
use Componenta\Image\ImageCompressionLimits;

test('invalid codec and resource configuration implements the domain contract', function (): void {
    foreach ([
        fn() => new ImageCompressionLimits(maxPixels: 0),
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
