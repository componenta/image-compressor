<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\Codec\ProcessorCompressor;
use Componenta\Image\Compressor\Exception\CompressionConfigurationException;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Gd\GdEncodingOptions;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\ImageEncodingOptionsInterface;
use Componenta\Image\Processing\ImageGeometryOptions;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;
use Componenta\Image\Processing\ImageResize;

test('generic compression adapts engine-owned settings and preserves the format', function (): void {
    $encoding = new class implements ImageEncodingOptionsInterface {
        public string $targetMimeType { get => 'image/x-custom'; }
    };
    $limits = new ImageProcessingLimits(maxOutputBytes: 8);
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('supports')->with('image/x-custom', 'image/x-custom')->willReturn(true);
    $processor->expects($this->once())->method('process')->with(
        'original',
        $this->callback(static fn(ImageProcessingOptions $options): bool => $options->encodingOptions === $encoding),
        $this->identicalTo($limits),
    )->willReturn('small');
    $codec = new ProcessorCompressor($processor, new ImageProcessingOptions('image/x-custom', ['image/x-custom']), 'custom', $limits);
    expect($codec->supports('image/png'))->toBeFalse();
    expect($codec->supports('IMAGE/X-CUSTOM'))->toBeTrue();
    expect($codec->compress('original', new ImageCompressionOptions(encodingOptions: $encoding))->content)->toBe('small');
});

test('generic compression rejects geometry, foreign targets, and ambiguous settings', function (): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    expect(fn() => new ProcessorCompressor($processor, new ImageProcessingOptions('image/png', ['image/jpeg']), 'png'))
        ->toThrow(CompressionConfigurationException::class);
    expect(fn() => new ProcessorCompressor($processor, new ImageProcessingOptions('image/png', ['image/png'], new ImageGeometryOptions(resize: ImageResize::fit(2, 2))), 'png'))
        ->toThrow(CompressionConfigurationException::class);
    $codec = new ProcessorCompressor($processor, new ImageProcessingOptions('image/png', ['image/png']), 'png');
    $foreign = new GdEncodingOptions('image/webp');
    expect(fn() => $codec->compress('raw', new ImageCompressionOptions(encodingOptions: $foreign)))
        ->toThrow(CompressionException::class, 'match the codec target');
    expect(fn() => new ImageCompressionOptions(quality: 80, encodingOptions: $foreign))->toThrow(CompressionException::class);
    expect(fn() => $codec->compress('raw', new ImageCompressionOptions(compressionLevel: 6)))->toThrow(CompressionException::class);
});

test('generic compression enforces output limits before the onlyIfSmaller policy', function (): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willReturn('longer');
    $configuration = new ImageProcessingOptions('image/x-custom', ['image/x-custom']);
    $codec = new ProcessorCompressor($processor, $configuration, 'custom', new ImageProcessingLimits(maxOutputBytes: 6));
    expect($codec->compress('raw', new ImageCompressionOptions(onlyIfSmaller: true))->content)->toBe('raw');
    $limited = new ProcessorCompressor($processor, $configuration, 'custom', new ImageProcessingLimits(maxOutputBytes: 5));
    expect(fn() => $limited->compress('raw', new ImageCompressionOptions(onlyIfSmaller: true)))->toThrow(CompressionException::class, 'output byte limit');
});

test('generic compression rejects convenience options one at a time', function (array $settings): void {
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->never())->method('process');
    $codec = new ProcessorCompressor($processor, new ImageProcessingOptions('image/png', ['image/png']), 'png');

    expect(fn () => $codec->compress('source', new ImageCompressionOptions(...$settings)))
        ->toThrow(CompressionException::class, 'Use engine-specific encodingOptions with a processor codec.');
})->with([
    'quality' => [['quality' => 80]],
    'compression' => [['compressionLevel' => 3]],
    'speed' => [['avifSpeed' => 6]],
]);

test('generic compression without options returns the processed bytes without diagnostics', function (): void {
    $encoding = new GdEncodingOptions('image/png', compressionLevel: 2);
    $configuration = new ImageProcessingOptions($encoding, ['image/png']);
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('process')->with('source', $configuration)->willReturn('processed bytes');
    $codec = new ProcessorCompressor($processor, $configuration, 'png');

    set_error_handler(static function (int $level, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $level, $file, $line);
    });
    try {
        $result = $codec->compress('source');
    } finally {
        restore_error_handler();
    }

    expect($result->content)->toBe('processed bytes');
});

test('built-in GD codec forwards explicit engine options', function (): void {
    $encoding = new GdEncodingOptions('image/webp', lossless: true);
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('process')->with(
        'raw',
        $this->callback(static fn(ImageProcessingOptions $options): bool => $options->encodingOptions === $encoding),
        $this->isInstanceOf(ImageProcessingLimits::class),
    )->willReturn('out');
    expect((new GdWebPCompressor(processor: $processor))->compress('raw', new ImageCompressionOptions(encodingOptions: $encoding))->content)->toBe('out');
});


test('processor compressor rejects invalid result metadata at construction', function (string $extension): void {
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->never())->method('process');
    $processing = new ImageProcessingOptions('image/png', ['image/png']);
    expect(fn() => new ProcessorCompressor($processor, $processing, $extension))
        ->toThrow(\Componenta\Image\Compressor\Exception\CompressionConfigurationException::class);
})->with(['', '.png', 'jpeg', 'png.php', 'bad/path']);

test('processor compressor normalizes valid extension configuration', function (): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willReturn('result');
    $codec = new ProcessorCompressor($processor, new ImageProcessingOptions('image/png', ['image/png']), 'PNG');
    expect($codec->compress('source')->extension)->toBe('png');
});

test('the processor facade chains the original expected engine failure', function (): void {
    $original = new ImageProcessingException('Engine refused the image.', previous: new RuntimeException('Native cause.'));
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willThrowException($original);
    $codec = new ProcessorCompressor($processor, new ImageProcessingOptions('image/png', ['image/png']), 'png');

    expect(fn() => $codec->compress('raw'))->toThrow(function (CompressionException $failure) use ($original): void {
        expect($failure->getMessage())->toBe('Engine refused the image.')
            ->and($failure->getPrevious())->toBe($original);
    });
});

test('unexpected engine errors propagate through the processor facade unchanged', function (): void {
    $original = new LogicException('A broken integration.');
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willThrowException($original);
    $codec = new ProcessorCompressor($processor, new ImageProcessingOptions('image/png', ['image/png']), 'png');

    expect(fn() => $codec->compress('raw'))->toThrow(function (LogicException $failure) use ($original): void {
        expect($failure)->toBe($original);
    });
});

test('the processor facade reports invalid output with its own exception and no previous failure', function (
    string $encoded,
    string $message,
): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willReturn($encoded);
    $codec = new ProcessorCompressor(
        $processor,
        new ImageProcessingOptions('image/png', ['image/png']),
        'png',
        limits: new ImageProcessingLimits(maxOutputBytes: 3),
    );

    expect(fn() => $codec->compress('raw'))->toThrow(function (CompressionException $failure) use ($message): void {
        expect($failure->getMessage())->toBe($message)
            ->and($failure->getPrevious())->toBeNull();
    });
})->with([
    'empty' => ['', 'Image processor returned empty content.'],
    'too large' => ['over', 'Encoded image exceeds the output byte limit.'],
]);

test('the processor facade rejects excess input before invoking the engine', function (): void {
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->never())->method('process');
    $codec = new ProcessorCompressor(
        $processor,
        new ImageProcessingOptions('image/png', ['image/png']),
        'png',
        limits: new ImageProcessingLimits(maxInputBytes: 3),
    );

    expect(fn() => $codec->compress('over'))->toThrow(function (CompressionException $failure): void {
        expect($failure->getMessage())->toBe('Image source exceeds the input byte limit.')
            ->and($failure->getPrevious())->toBeNull();
    });
});

test('onlyIfSmaller keeps the encoded result only when its byte count is strictly smaller', function (
    string $encoded,
    string $expected,
): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willReturn($encoded);
    $codec = new ProcessorCompressor($processor, new ImageProcessingOptions('image/png', ['image/png']), 'png');

    expect($codec->compress('raw', new ImageCompressionOptions(onlyIfSmaller: true))->content)->toBe($expected);
})->with([
    'smaller' => ['ok', 'ok'],
    'same byte count' => ['new', 'raw'],
    'larger' => ['more', 'raw'],
]);
