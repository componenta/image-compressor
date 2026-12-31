<?php

declare(strict_types=1);

use Componenta\Mime\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Factory\ImageCompressorFactory;
use Componenta\Image\Compressor\Tests\Support\ImageFixtureEncoder;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessorInterface;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorInterface;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\CompressedImage;
use Psr\Http\Message\StreamInterface;
use Psr\Container\ContainerInterface;
use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;

test('empty construction uses no registered codecs and positional codecs use the default detector', function (): void {
    $image = imagecreatetruecolor(8, 8);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagejpeg($image));
    $empty = new ImageCompressor();
    expect($empty->canCompress($source))->toBeFalse();
    $service = new ImageCompressor([new GdJpegCompressor()]);
    expect($service->canCompress($source))->toBe((new GdJpegCompressor())->supports('image/jpeg'));
    if ((new GdJpegCompressor())->supports('image/jpeg')) {
        expect($service->compress($source)->mimeType)->toBe('image/jpeg');
    }
});

test('default factory registers exactly the available built-in codecs and matches container defaults', function (): void {
    $service = ImageCompressor::createDefault();
    $container = $this->createStub(ContainerInterface::class);
    $container->method('has')->willReturn(false);
    $fromContainer = (new ImageCompressorFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $codecs = [
        'image/jpeg' => new GdJpegCompressor(),
        'image/png' => new GdPngCompressor(),
        'image/webp' => new GdWebPCompressor(),
        'image/avif' => new GdAvifCompressor(),
    ];
    foreach ($codecs as $source => $codec) {
        $expected = $codec->supports($source);
        expect($service->canCompressFormat($source))->toBe($expected);
        expect($fromContainer->canCompressFormat($source))->toBe($expected);
    }
});

test('static factory forwards the supplied detector and shared limits', function (): void {
    $image = imagecreatetruecolor(3, 2);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagejpeg($image));
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->exactly(2))->method('detectMimeType')->with($source)->willReturn(new MimeType('image/jpeg'));
    $limits = new ImageProcessingLimits(maxPixels: 5);
    $service = ImageCompressor::createDefault(detector: $detector, limits: $limits);
    expect($service->canCompress($source))->toBeTrue();
    expect(fn() => $service->compress($source))->toThrow(CompressionException::class, 'dimensions exceed');
});

test('positional constructor accepts codecs then detector and limits', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->once())->method('detectMimeType')->with('bytes')->willReturn(new MimeType('image/jpeg'));
    $service = new ImageCompressor([new GdJpegCompressor()], $detector, new ImageProcessingLimits(maxInputBytes: 5));
    expect($service->canCompress('bytes'))->toBe((new GdJpegCompressor())->supports('image/jpeg'));
    expect($service->canCompress('longer'))->toBeFalse();
});

test('container factory preserves a custom replacement even when it supports a different source format', function (): void {
    $replacement = new class implements ImageCompressorInterface {
        public function supports(string $mimeType): bool
        {
            return $mimeType === 'image/gif';
        }

        public function compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage
        {
            return new CompressedImage('custom', 'image/gif', 'gif');
        }
    };
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnCallback(static fn(string $id): bool => $id === GdJpegCompressor::class);
    $container->expects($this->once())->method('get')->with(GdJpegCompressor::class)->willReturn($replacement);
    $service = (new ImageCompressorFactory())(new ContainerValue($container, new Config([], new Environment([]))));

    expect($service->canCompressFormat('image/gif'))->toBeTrue();
});

test('unavailable built-in compressors are excluded before any source is detected', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('supports')->willReturn(false);
    $services = [
        MimeTypeDetectorInterface::class => $detector,
        GdJpegCompressor::class => new GdJpegCompressor(processor: $processor),
        GdPngCompressor::class => new GdPngCompressor(processor: $processor),
        GdWebPCompressor::class => new GdWebPCompressor(processor: $processor),
        GdAvifCompressor::class => new GdAvifCompressor(processor: $processor),
    ];
    $container = $this->createStub(ContainerInterface::class);
    $container->method('has')->willReturnCallback(static fn (string $id): bool => isset($services[$id]));
    $container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);
    $service = (new ImageCompressorFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $file = tempnam(sys_get_temp_dir(), 'compression-no-codec-');
    try {
        file_put_contents($file, 'source');

        expect($service->canCompress('source'))->toBeFalse()
            ->and($service->canCompressFile($file))->toBeFalse()
            ->and(fn () => $service->compress('source'))->toThrow(CompressionException::class, 'No image compressors are registered.');
    } finally {
        unlink($file);
    }
});

test('default composition omits an unavailable native encoder', function (): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Process execution is unavailable.');
    }
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    $script = 'require ' . var_export($autoload, true) . '; '
        . 'if (function_exists("imageavif")) { exit(3); } '
        . '$service = \\Componenta\Image\Compressor\ImageCompressor::createDefault(); '
        . 'if ($service->canCompressFormat("image/avif")) { exit(4); } '
        . 'foreach (\\Componenta\Image\Compressor\\Internal\\DefaultCodecs::create(new \\Componenta\Image\Processing\\ImageProcessingLimits()) as $codec) { if ($codec instanceof \\Componenta\Image\Compressor\\Codec\\GdAvifCompressor) { exit(5); } } '
        . 'echo "ok";';
    $process = proc_open(
        [PHP_BINARY, '-d', 'disable_functions=imageavif', '-r', $script],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    expect(is_resource($process))->toBeTrue();
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);

    expect($stderr)->toBe('')
        ->and($status)->toBe(0)
        ->and($stdout)->toBe('ok');
});
