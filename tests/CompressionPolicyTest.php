<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Tests;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressionLimits;
use Componenta\Image\Compressor\Tests\Support\ImageFixtureEncoder;
use PHPUnit\Framework\TestCase;

final class CompressionPolicyTest extends TestCase
{
    public function testOnlyIfSmallerDoesNotIncreaseByteCount(): void
    {
        $image = imagecreatetruecolor(16, 16);
        self::assertInstanceOf(\GdImage::class, $image);
        $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image, null, 9));
        $compressed = (new GdPngCompressor())->compress(
            $source,
            new ImageCompressionOptions(compressionLevel: 0, onlyIfSmaller: true),
        );
        self::assertSame($source, $compressed->content);
    }

    public function testPngRejectsLossyQuality(): void
    {
        $this->expectException(CompressionException::class);
        (new GdPngCompressor())->compress('unused', new ImageCompressionOptions(quality: 80));
    }

    public function testOnlyIfSmallerDoesNotBypassTheEncodingOutputLimit(): void
    {
        $image = imagecreatetruecolor(64, 64);
        self::assertInstanceOf(\GdImage::class, $image);
        $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image, null, 9));
        $codec = new GdPngCompressor(limits: new ImageCompressionLimits(maxOutputBytes: strlen($source)));

        $this->expectException(CompressionException::class);
        $this->expectExceptionMessage('output byte limit');
        $codec->compress($source, new ImageCompressionOptions(compressionLevel: 0, onlyIfSmaller: true));
    }
}
