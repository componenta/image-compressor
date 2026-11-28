<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Tests\Support\ImageFixtureEncoder;

test('direct GD codec rejects oversized encoded images', function (): void {
    $image = imagecreatetruecolor(16, 16);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    $result = (new GdPngCompressor())->compress($source);
    $exact = new GdPngCompressor(limits: new ImageProcessingLimits(maxOutputBytes: $result->size));
    expect($exact->compress($source)->content)->toBe($result->content);
    $small = new GdPngCompressor(limits: new ImageProcessingLimits(maxOutputBytes: $result->size - 1));
    expect(fn() => $small->compress($source))->toThrow(CompressionException::class, 'output byte limit');
});

test('invalid output limit is rejected', function (): void {
    expect(fn() => new ImageProcessingLimits(maxOutputBytes: 0))->toThrow(InvalidArgumentException::class);
});
