<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\Tests\Support\ImageFixtureEncoder;

function compressorAvifBox(string $type, string $payload): string
{
    return pack('N', strlen($payload) + 8) . $type . $payload;
}

function compressorAvifMetadata(string $properties): string
{
    return compressorAvifBox('meta', pack('N', 0)
        . compressorAvifBox('iprp', compressorAvifBox('ipco', $properties)));
}

test('AVIF rejects duplicate metadata before reading its properties', function (): void {
    $codec = new GdAvifCompressor();
    if (!$codec->supports('image/avif')) {
        $this->markTestSkipped('AVIF codec unavailable.');
    }
    $image = imagecreatetruecolor(16, 8);
    $valid = ImageFixtureEncoder::capture(static fn(): bool => imageavif($image, null, 80));
    $property = compressorAvifBox('ispe', pack('N3', 0, 16, 8));
    $source = $valid . compressorAvifMetadata(str_repeat($property, 100000));
    expect(getimagesizefromstring($source)['mime'])->toBe('image/avif');
    expect(strlen($source))->toBeLessThan(33554432);
    expect(fn() => $codec->compress($source))->toThrow(CompressionException::class, 'Duplicate AVIF metadata box');
});
