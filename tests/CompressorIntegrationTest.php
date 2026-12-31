<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Factory\ImageCompressorFactory;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Tests\Support\ImageFixtureEncoder;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Container\ContainerInterface;
use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;

test('factory integrates the current MIME detector with one-shot PSR-7 input', function (): void {
    $container = $this->createStub(ContainerInterface::class);
    $container->method('has')->willReturn(false);
    $service = (new ImageCompressorFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $image = imagecreatetruecolor(3, 2);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    $stream = new NoSeekStream(Utils::streamFor($source));
    expect($service->canCompress($stream))->toBeFalse();
    $result = $service->compress($stream);
    expect($result->mimeType)->toBe('image/png');
    expect(imagecreatefromstring($result->content))->toBeInstanceOf(GdImage::class);
});

test('the standard factory forwards the configured geometry limits to built-in codecs', function (): void {
    $limits = new ImageProcessingLimits(maxPixels: 5);
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnCallback(
        static fn(string $id): bool => $id === ImageProcessingLimits::class,
    );
    $container->expects($this->once())->method('get')->with(ImageProcessingLimits::class)->willReturn($limits);
    $service = (new ImageCompressorFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $image = imagecreatetruecolor(3, 2);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    expect(fn() => $service->compress($source))->toThrow(CompressionException::class, 'dimensions exceed');
});

test('direct codec factory forwards the configured output limits', function (): void {
    $limits = new ImageProcessingLimits(maxOutputBytes: 1);
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnMap([[ImageProcessingLimits::class, true]]);
    $container->expects($this->once())->method('get')->with(ImageProcessingLimits::class)->willReturn($limits);
    $codec = (new \Componenta\Image\Compressor\Factory\GdPngCompressorFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $image = imagecreatetruecolor(3, 2);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    expect(fn() => $codec->compress($source))->toThrow(CompressionException::class, 'output byte limit');
});
