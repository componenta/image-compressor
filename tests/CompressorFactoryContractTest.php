<?php

declare(strict_types=1);

use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Codec\{GdAvifCompressor, GdJpegCompressor, GdPngCompressor, GdWebPCompressor};
use Componenta\Image\Compressor\Factory\{GdAvifCompressorFactory, GdJpegCompressorFactory, GdPngCompressorFactory, GdWebPCompressorFactory, ImageCompressorFactory};
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorConfigProvider;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Tests\Support\ImageFixtureEncoder;
use Componenta\Config\ConfigKey;
use Psr\Container\ContainerInterface;

dataset('compressor codec factories', [
    [GdAvifCompressorFactory::class, GdAvifCompressor::class, 'image/avif'],
    [GdJpegCompressorFactory::class, GdJpegCompressor::class, 'image/jpeg'],
    [GdPngCompressorFactory::class, GdPngCompressor::class, 'image/png'],
    [GdWebPCompressorFactory::class, GdWebPCompressor::class, 'image/webp'],
]);

test('each codec factory registers correctly and validates configured limits', function (string $factory, string $codec, string $mime): void {
    $registrations = (new ImageCompressorConfigProvider())()[ConfigKey::DEPENDENCIES][ConfigKey::FACTORIES];
    expect($registrations[$codec])->toBe($factory);
    $unbound = $this->createMock(ContainerInterface::class);
    $unbound->method('has')->willReturn(false);
    $unbound->expects($this->never())->method('get');
    $defaultContext = new ContainerValue($unbound, new Config([], new Environment([])));
    expect((new $factory())($defaultContext))->toBeInstanceOf($codec);

    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnMap([[ImageProcessingLimits::class, true]]);
    $container->expects($this->once())->method('get')->with(ImageProcessingLimits::class)->willReturn(new ImageProcessingLimits(maxOutputBytes: 1));
    $context = new ContainerValue($container, new Config([], new Environment([])));
    $instance = (new $factory())($context);
    expect($instance)->toBeInstanceOf($codec);
    if ($instance->supports($mime)) {
        $image = imagecreatetruecolor(3, 2);
        $source = ImageFixtureEncoder::capture(static fn(): bool => match ($mime) {
            'image/avif' => imageavif($image),
            'image/jpeg' => imagejpeg($image),
            'image/png' => imagepng($image),
            'image/webp' => imagewebp($image),
        });
        expect(fn() => $instance->compress($source))->toThrow(CompressionException::class, 'output byte limit');
    }
    $invalid = $this->createMock(ContainerInterface::class);
    $invalid->method('has')->willReturn(true);
    $invalid->expects($this->once())->method('get')->with(ImageProcessingLimits::class)->willReturn(null);
    expect(fn() => (new $factory())(new ContainerValue($invalid, new Config([], new Environment([])))))
        ->toThrow(InvalidContainerValueException::class);
})->with('compressor codec factories');

test('main factory rejects present invalid dependencies instead of using defaults', function (string $id, mixed $value): void {
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnCallback(static fn(string $key): bool => $key === $id);
    $container->expects($this->once())->method('get')->with($id)->willReturn($value);
    expect(fn() => (new ImageCompressorFactory())(new ContainerValue($container, new Config([], new Environment([])))))
        ->toThrow(InvalidContainerValueException::class);
})->with([
    [MimeTypeDetectorInterface::class, null],
    [MimeTypeDetectorInterface::class, false],
    [MimeTypeDetectorInterface::class, new stdClass()],
    [ImageProcessingLimits::class, null],
    [ImageProcessingLimits::class, new stdClass()],
    [GdJpegCompressor::class, null],
    [GdPngCompressor::class, new stdClass()],
    [GdWebPCompressor::class, false],
    [GdAvifCompressor::class, 'invalid'],
]);

test('factory does not swallow a configured service lookup failure', function (): void {
    $error = new class('unavailable') extends RuntimeException implements \Psr\Container\NotFoundExceptionInterface {};
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturn(true);
    $container->expects($this->once())->method('get')->with(MimeTypeDetectorInterface::class)->willThrowException($error);
    try {
        (new ImageCompressorFactory())(new ContainerValue($container, new Config([], new Environment([]))));
        $this->fail('Expected the original container error.');
    } catch (\Psr\Container\NotFoundExceptionInterface $caught) {
        expect($caught)->toBe($error);
    }
});
