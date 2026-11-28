<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Tests;

use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\ImageCompressionLimits;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Tests\Support\ImageFixtureEncoder;
use PHPUnit\Framework\TestCase;

final class CompressorGdSafetyTest extends TestCase
{
    public function testDirectCodecRejectsUnsupportedSourceFormat(): void
    {
        $codec = new GdJpegCompressor();
        self::assertFalse($codec->supports('image/png'));
        $this->expectException(CompressionException::class);
        $codec->compress($this->png());
    }

    public function testDirectCodecEnforcesDimensionLimit(): void
    {
        $codec = new GdPngCompressor(limits: new ImageCompressionLimits(maxPixels: 3));
        $this->expectException(CompressionException::class);
        $codec->compress($this->png());
    }

    public function testDirectCodecEnforcesByteLimit(): void
    {
        $codec = new GdPngCompressor(limits: new ImageCompressionLimits(maxInputBytes: 3));
        $this->expectException(CompressionException::class);
        $codec->compress($this->png());
    }

    public function testOutputIsDecodableAndDimensionsArePreserved(): void
    {
        $image = (new GdPngCompressor())->compress($this->png());
        $decoded = imagecreatefromstring($image->content);
        self::assertInstanceOf(\GdImage::class, $decoded);
        self::assertSame(2, imagesx($decoded));
        self::assertSame(2, imagesy($decoded));
        self::assertSame('image/png', $image->mimeType);
    }

    public function testCodecFailureDoesNotLeakOutputBuffer(): void
    {
        $raw = $this->png();
        ob_start();
        try {
            echo 'caller';
            $level = ob_get_level();
            try {
                (new GdPngCompressor(limits: new ImageCompressionLimits(maxOutputBytes: 1)))->compress($raw);
                self::fail('Expected encoding failure.');
            } catch (CompressionException $error) {
                self::assertStringContainsString('output byte limit', $error->getMessage());
                self::assertSame($level, ob_get_level());
                self::assertSame('caller', ob_get_contents());
            }
        } finally {
            ob_end_clean();
        }
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(2, 2);
        self::assertInstanceOf(\GdImage::class, $image);

        return ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    }
}
