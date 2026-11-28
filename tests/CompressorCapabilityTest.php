<?php

declare(strict_types=1);

use Componenta\Detector\Exception\DetectorExceptionInterface;
use Componenta\Detector\FinfoDetector;
use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorInterface;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

final class CompressorCapabilityCodec implements ImageCompressorInterface
{
    /** @var list<string> */
    public array $checked = [];

    public function __construct(private readonly bool $available = true) {}

    public function supports(string $mimeType): bool
    {
        $this->checked[] = $mimeType;

        // A deliberately permissive codec ensures non-image types are rejected
        // by the orchestrator, not merely by GD's built-in MIME allowlist.
        return $this->available && in_array($mimeType, ['image/jpeg', 'image/pjpeg', 'text/plain'], true);
    }

    public function compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage
    {
        throw new LogicException('A capability check must not invoke image processing.');
    }
}

function compressorCapabilityFixture(string $bytes): string
{
    $path = tempnam(sys_get_temp_dir(), 'image-capability-');
    if ($path === false || file_put_contents($path, $bytes) !== strlen($bytes)) {
        if ($path !== false) {
            unlink($path);
        }
        throw new RuntimeException('Unable to create capability fixture.');
    }

    return $path;
}

test('format checks use normalized MIME types without detection or processing', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = new CompressorCapabilityCodec();
    $service = new ImageCompressor([$codec], $detector);

    expect($service->canCompressFormat('image/jpeg'))->toBeTrue();
    expect($service->canCompressFormat(" \t" . strtoupper('image/jpeg') . "\t "))->toBeTrue();
    expect($service->canCompressFormat('image/pjpeg'))->toBeTrue();
    expect($service->canCompressFormat('image/gif'))->toBeFalse();
    expect($codec->checked)->toBe(['image/jpeg', 'image/jpeg', 'image/pjpeg', 'image/gif']);
});

test('format checks reject non-image, malformed and parameterized source MIME types', function (string $mime): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = new CompressorCapabilityCodec();
    $service = new ImageCompressor([$codec], $detector);

    expect($service->canCompressFormat($mime))->toBeFalse();
    expect($codec->checked)->toBe([]);
})->with([
    '', 'text/plain', 'application/octet-stream', 'jpg', '.png', 'image/*',
    'image/png; charset=utf-8', 'image/png;', 'image/png/extra',
    "image/png\0", "\nimage/png", "image/png\r\n",
]);

test('capability checks reflect codec registration and availability', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $service = new ImageCompressor(detector: $detector);
    expect($service->canCompressFormat('image/jpeg'))->toBeFalse();
    $service->addCompressor(new CompressorCapabilityCodec());
    expect($service->canCompressFormat('image/jpeg'))->toBeTrue();

    $unavailable = new ImageCompressor([new CompressorCapabilityCodec(false)], $detector);
    expect($unavailable->canCompressFormat('image/jpeg'))->toBeFalse();
});

test('file, byte and seekable stream checks agree and use the exact bounded bytes', function (): void {
    $bytes = "source\0bytes";
    $path = compressorCapabilityFixture($bytes);
    try {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->exactly(3))->method('detectMimeType')->with($bytes)->willReturn(new MimeType('image/jpeg'));
        $codec = new CompressorCapabilityCodec();
        $service = new ImageCompressor([$codec], $detector, new ImageProcessingLimits(maxInputBytes: strlen($bytes)));
        $stream = Utils::streamFor($bytes);
        $stream->seek(3);
        $oneShot = new NoSeekStream(Utils::streamFor($bytes));

        expect($service->canCompressFile($path))->toBeTrue();
        expect($service->canCompress($bytes))->toBeTrue();
        expect($service->canCompress($stream))->toBeTrue();
        expect($stream->tell())->toBe(3);
        expect($service->canCompress($oneShot))->toBeFalse();
        expect($oneShot->tell())->toBe(0);
        expect($codec->checked)->toBe(['image/jpeg', 'image/jpeg', 'image/jpeg']);
        expect(file_get_contents($path))->toBe($bytes);
    } finally {
        unlink($path);
    }
});

test('file checks return false for invalid paths and input byte limits without detection', function (string $kind): void {
    $fixture = compressorCapabilityFixture('oversize');
    try {
        $path = match ($kind) {
            'missing' => $fixture . '.missing',
            'directory' => dirname($fixture),
            'empty' => '',
            'null byte' => $fixture . "\0",
            'wrapper' => 'php://memory',
            'file wrapper' => 'file://' . $fixture,
            'remote' => 'https://example.invalid/image.jpg',
            'oversize' => $fixture,
        };
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->never())->method('detectMimeType');
        $service = new ImageCompressor([new CompressorCapabilityCodec()], $detector, new ImageProcessingLimits(maxInputBytes: 7));

        expect($service->canCompressFile($path))->toBeFalse();
    } finally {
        unlink($fixture);
    }
})->with(['missing', 'directory', 'empty', 'null byte', 'wrapper', 'file wrapper', 'remote', 'oversize']);

test('file and byte probes agree on detection failure and unsupported detected formats', function (?string $detected): void {
    $bytes = 'fixture';
    $path = compressorCapabilityFixture($bytes);
    try {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->exactly(2))->method('detectMimeType')->with($bytes)->willReturnCallback(
            static fn(): ?MimeType => match ($detected) {
                null => null,
                'failure' => throw new class('Detection failed.') extends RuntimeException implements DetectorExceptionInterface {},
                default => new MimeType($detected),
            },
        );
        $codec = new CompressorCapabilityCodec();
        $service = new ImageCompressor([$codec], $detector);
        expect($service->canCompress($bytes))->toBeFalse();
        expect($service->canCompressFile($path))->toBeFalse();
        expect($codec->checked)->toBe($detected === 'image/gif' ? ['image/gif', 'image/gif'] : []);
    } finally {
        unlink($path);
    }
})->with([[null], ['failure'], ['image/gif'], ['text/plain']]);

test('actual operations reject non-image MIME types before invoking even permissive codecs', function (): void {
    $detector = $this->createStub(MimeTypeDetectorInterface::class);
    $detector->method('detectMimeType')->willReturn(new MimeType('text/plain'));
    $codec = new CompressorCapabilityCodec();
    $service = new ImageCompressor([$codec], $detector);

    try {
        $service->compress('source');
        $this->fail('Expected a domain failure.');
    } catch (CompressionExceptionInterface) {
        expect($codec->checked)->toBe([]);
    }
});

test('file probes use real MIME detection and built-in codec availability regardless of extension', function (): void {
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    try {
        imagejpeg($image);
        $source = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!is_string($source) || $source === '') {
        throw new RuntimeException('Unable to encode image fixture.');
    }
    $path = compressorCapabilityFixture($source);
    try {
        $codec = new GdJpegCompressor();
        $service = new ImageCompressor([$codec], new FinfoDetector());
        $expected = $codec->supports('image/jpeg');
        expect($service->canCompressFormat('image/jpeg'))->toBe($expected);
        expect($service->canCompressFile($path))->toBe($expected);
        expect($service->canCompress($source))->toBe($expected);
    } finally {
        unlink($path);
    }
});


test('compressor format checks stop at the first matching codec and empty registries do not read sources', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $first = new CompressorCapabilityCodec(false);
    $second = new CompressorCapabilityCodec();
    $last = new CompressorCapabilityCodec();
    $service = new ImageCompressor([$first, $second, $last], $detector);
    expect($service->canCompressFormat('image/jpeg'))->toBeTrue();
    expect($first->checked)->toBe(['image/jpeg']);
    expect($second->checked)->toBe(['image/jpeg']);
    expect($last->checked)->toBe([]);

    $empty = new ImageCompressor(detector: $detector);
    $stream = $this->createMock(StreamInterface::class);
    $stream->expects($this->never())->method('isSeekable');
    expect($empty->canCompress($stream))->toBeFalse();
    expect($empty->canCompressFile('unreadable-source'))->toBeFalse();
});

test('a custom detector domain failure is translated without losing its cause', function (): void {
    $cause = new class('Detection failed.') extends RuntimeException implements DetectorExceptionInterface {};
    $detector = $this->createStub(MimeTypeDetectorInterface::class);
    $detector->method('detectMimeType')->willThrowException($cause);
    $service = new ImageCompressor([new CompressorCapabilityCodec()], $detector);
    try {
        $service->compress('source');
        $this->fail('Expected a compression failure.');
    } catch (CompressionExceptionInterface $error) {
        expect($error->getPrevious())->toBe($cause);
    }
});

test('unexpected detector defects are not treated as negative capabilities', function (): void {
    $cause = new LogicException('Unexpected detector defect.');
    $detector = $this->createStub(MimeTypeDetectorInterface::class);
    $detector->method('detectMimeType')->willThrowException($cause);
    $service = new ImageCompressor([new CompressorCapabilityCodec()], $detector);
    try {
        $service->canCompress('source');
        $this->fail('Expected the original detector defect.');
    } catch (LogicException $error) {
        expect($error)->toBe($cause);
    }
});

test('empty compressor registry rejects execution without acquiring a stream or file', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $stream = $this->createMock(StreamInterface::class);
    $stream->expects($this->never())->method('isSeekable');
    $stream->expects($this->never())->method('read');
    $service = new ImageCompressor(detector: $detector);
    expect(fn() => $service->compress($stream))->toThrow(\Componenta\Image\Compressor\Exception\CompressionException::class, 'No image compressors are registered');
    expect(fn() => $service->compressFile('unreadable-source'))->toThrow(\Componenta\Image\Compressor\Exception\CompressionException::class, 'No image compressors are registered');
});

test('explicit encoding cannot request a different format even for a custom compressor', function (): void {
    $detector = $this->createStub(MimeTypeDetectorInterface::class);
    $detector->method('detectMimeType')->willReturn(new \Componenta\Detector\MimeType('image/pjpeg'));
    $codec = $this->createMock(\Componenta\Image\Compressor\ImageCompressorInterface::class);
    $codec->method('supports')->willReturn(true);
    $codec->expects($this->never())->method('compress');
    $service = new ImageCompressor([$codec], $detector);
    $options = new \Componenta\Image\Compressor\ImageCompressionOptions(
        encodingOptions: new \Componenta\Image\Gd\GdEncodingOptions('image/png'),
    );
    expect(fn() => $service->compress('source', $options))->toThrow(\Componenta\Image\Compressor\Exception\CompressionException::class, 'match the source image format');
});
