<?php

declare(strict_types=1);

use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionStreamPositionRestoreExceptionInterface;
use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorInterface;
use Psr\Http\Message\StreamInterface;

test('a restoration failure is never hidden by the capability probe', function (bool $probe, bool $readFails): void {
    $restoreError = new RuntimeException('seek failed');
    $readError = new RuntimeException('read failed');
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willReturn(true);
    $stream->method('tell')->willReturn(7);
    $stream->expects($this->once())->method('rewind');
    $stream->expects($this->once())->method('seek')->with(7)->willThrowException($restoreError);
    $stream->method('eof')->willReturnOnConsecutiveCalls(false, true);
    if ($readFails) {
        $stream->method('read')->willThrowException($readError);
    } else {
        $stream->method('read')->willReturn('bytes');
    }
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = $this->createStub(ImageCompressorInterface::class);
    $service = new ImageCompressor(detector: $detector);
    $service->addCompressor($codec);
    try {
        if ($probe) {
            $service->canCompress($stream);
        } else {
            $service->compress($stream);
        }
        $this->fail('Expected stream restoration failure.');
    } catch (CompressionStreamPositionRestoreExceptionInterface $error) {
        expect($error)->toBeInstanceOf(CompressionStreamExceptionInterface::class);
        expect($error)->not->toBeInstanceOf(CompressionExceptionInterface::class);
        expect($error->getPrevious())->toBe($restoreError);
        if ($readFails) {
            expect($error->readFailure)->toBeInstanceOf(CompressionStreamExceptionInterface::class);
            expect($error->readFailure->getPrevious())->toBe($readError);
        } else {
            expect($error->readFailure)->toBeNull();
        }
    }
})->with([true, false])->with([true, false]);

test('a non-progressing stream is rejected without invoking detection', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willReturn(false);
    $stream->method('eof')->willReturn(false);
    $stream->expects($this->once())->method('read')->willReturn('');
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = $this->createStub(ImageCompressorInterface::class);
    $service = new ImageCompressor(detector: $detector);
    $service->addCompressor($codec);
    try {
        $service->compress($stream);
        $this->fail('Expected a stream failure.');
    } catch (CompressionStreamExceptionInterface $error) {
        expect($error->getMessage())->toContain('no progress');
        expect($error)->not->toBeInstanceOf(CompressionExceptionInterface::class);
    }
});

test('ordinary read failure restores the seekable source', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willReturn(true);
    $stream->method('tell')->willReturn(5);
    $stream->method('eof')->willReturn(false);
    $stream->method('read')->willThrowException(new RuntimeException('read failed'));
    $stream->expects($this->once())->method('seek')->with(5);
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = $this->createStub(ImageCompressorInterface::class);
    $service = new ImageCompressor(detector: $detector);
    $service->addCompressor($codec);
    expect($service->canCompress($stream))->toBeFalse();
});


test('stream capability probing converts a seekability failure into a negative result', function (): void {
    $stream = $this->createStub(StreamInterface::class);
    $stream->method('isSeekable')->willThrowException(new RuntimeException('seekability unavailable'));
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $service = new ImageCompressor([$this->createStub(ImageCompressorInterface::class)], $detector);
    expect($service->canCompress($stream))->toBeFalse();
});

test('the image source adapter honors the entire shared stream exception contract', function (): void {
    $cause = new class('external stream failure') extends \Exception implements \Componenta\Stdlib\Exception\StreamExceptionInterface {};
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willReturn(true);
    $stream->method('tell')->willReturn(2);
    $stream->method('eof')->willReturn(false);
    $stream->method('read')->willThrowException($cause);
    $stream->expects($this->once())->method('seek')->with(2);
    try {
        \Componenta\Image\Compressor\Internal\SourceReader::read($stream, 4);
        $this->fail('Expected image stream failure.');
    } catch (CompressionStreamExceptionInterface $error) {
        expect($error->getPrevious())->toBe($cause);
    }
});

test('an input byte limit failure remains a compression failure when restoration also fails', function (): void {
    $cause = new RuntimeException('restore failed');
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willReturn(true);
    $stream->method('tell')->willReturn(2);
    $stream->method('eof')->willReturn(false);
    $stream->method('read')->willReturnCallback(static fn(int $length): string => str_repeat('a', $length));
    $stream->expects($this->once())->method('seek')->with(2)->willThrowException($cause);
    try {
        \Componenta\Image\Compressor\Internal\SourceReader::read($stream, 3);
        $this->fail('Expected combined stream failure.');
    } catch (CompressionStreamPositionRestoreExceptionInterface $error) {
        expect($error->getPrevious())->toBe($cause);
        expect($error->readFailure)->toBeInstanceOf(CompressionExceptionInterface::class);
        expect($error->readFailure->getPrevious())->toBeInstanceOf(\Componenta\Stdlib\Exception\StreamSizeLimitException::class);
    }
});

test('a capability probe uses a single seekability decision and restores the caller position', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->expects($this->once())->method('isSeekable')->willReturn(true);
    $stream->method('tell')->willReturn(2);
    $stream->expects($this->once())->method('rewind');
    $stream->expects($this->once())->method('seek')->with(2);
    $stream->method('eof')->willReturnOnConsecutiveCalls(false, true);
    $stream->expects($this->once())->method('read')->willReturn('bytes');
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->once())->method('detectMimeType')->with('bytes')->willReturn(new MimeType('image/jpeg'));
    $service = new ImageCompressor([new \Componenta\Image\Compressor\\Codec\\GdJpegCompressor()], $detector);
    expect($service->canCompress($stream))->toBeTrue();
});
