<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Gd\GdEncodingOptions;
use Componenta\Image\Processing\Exception\ImageProcessingExceptionInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;

test('GD compressor uses the supplied processor contract and the same limits', function (): void {
    $limits = new ImageProcessingLimits(maxInputBytes: 12);
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('supports')->with('image/jpeg', 'image/jpeg')->willReturn(true);
    $processor->expects($this->once())->method('process')->with(
        'original',
        $this->callback(static fn(ImageProcessingOptions $options): bool =>
            $options->encodingOptions instanceof GdEncodingOptions
            && $options->encodingOptions->quality === 73
            && $options->allowedSourceMimeTypes === ['image/jpeg']),
        $this->identicalTo($limits),
    )->willReturn('result');
    $codec = new GdJpegCompressor(limits: $limits, processor: $processor);
    expect($codec->supports('image/jpeg'))->toBeTrue();
    expect($codec->compress('original', new ImageCompressionOptions(quality: 73))->content)->toBe('result');
});

test('GD compressor translates custom processing failures through the exception interface', function (): void {
    $failure = new class('codec failure') extends RuntimeException implements ImageProcessingExceptionInterface {};
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('process')->willThrowException($failure);
    try {
        (new GdJpegCompressor(processor: $processor))->compress('original');
        $this->fail('Expected compression failure.');
    } catch (CompressionException $error) {
        expect($error->getPrevious())->toBe($failure);
    }
});
