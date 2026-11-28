<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;

test('source MIME normalization preserves case and horizontal whitespace but not control bytes', function (): void {
    foreach ([['image/jpeg', new GdJpegCompressor()], ['image/png', new GdPngCompressor()], ['image/webp', new GdWebPCompressor()], ['image/avif', new GdAvifCompressor()]] as [$mime, $codec]) {
        // Native availability is orthogonal to MIME normalization.
        expect($codec->supports(" \t" . strtoupper($mime) . "\t "))->toBe($codec->supports($mime));
        foreach (["\0" . $mime, $mime . "\0", $mime . "\r\n", "\x0b" . $mime, $mime . "\x0b"] as $invalid) {
            expect($codec->supports($invalid))->toBeFalse();
        }
    }
});

test('JPEG aliases share one source capability and format policy', function (): void {
    $codec = new GdJpegCompressor();
    expect($codec->supports('image/jpg'))->toBe($codec->supports('image/jpeg'));
    expect($codec->supports('image/pjpeg'))->toBe($codec->supports('image/jpeg'));
});
