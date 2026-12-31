<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Tests;

use Componenta\Mime\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionStreamException;
use Componenta\Image\Compressor\Exception\CompressionStreamPositionRestoreException;
use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Stdlib\Exception\StreamSizeLimitException;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

final class CompressorStreamContractTest extends TestCase
{
    public function testOneShotStreamIsReadOnlyOnceAndProbeDoesNotConsumeIt(): void
    {
        $stream = $this->stream('image-bytes', false, 0);
        $service = $this->service('image-bytes', detections: 1);
        self::assertFalse($service->canCompress($stream));
        self::assertSame('result', $service->compress($stream)->content);
        self::assertTrue($stream->eof());
    }

    public function testSeekableStreamIsReadFromStartAndPositionIsPreserved(): void
    {
        $stream = $this->stream('image-bytes', true, 3);
        $service = $this->service('image-bytes', detections: 2);
        self::assertTrue($service->canCompress($stream));
        self::assertSame(3, $stream->tell());
        self::assertSame('result', $service->compress($stream)->content);
        self::assertSame(3, $stream->tell());
    }

    public function testExactInputLimitPreservesTheBorrowedStream(): void
    {
        $bytes = "a\0bcd";
        $stream = Utils::streamFor($bytes);
        $stream->seek(2);
        $service = $this->service($bytes, 1, new ImageProcessingLimits(maxInputBytes: strlen($bytes)));

        self::assertSame('result', $service->compress($stream)->content);
        self::assertSame(2, $stream->tell());
        self::assertSame('bcd', $stream->read(3));
    }

    public function testByteLimitIsEnforcedAndPositionRestoredOnFailure(): void
    {
        $stream = $this->stream('too-large', true, 2);
        $service = $this->service('unused', 0, new ImageProcessingLimits(maxInputBytes: 3));
        self::assertFalse($service->canCompress($stream));
        try {
            $service->compress($stream);
            self::fail('Expected input limit failure.');
        } catch (CompressionException $error) {
            self::assertSame('Image source exceeds the input byte limit.', $error->getMessage());
            self::assertInstanceOf(StreamSizeLimitException::class, $error->getPrevious());
            self::assertSame(2, $stream->tell());
        }
    }

    public function testInputLimitAndPositionFailureRetainBothCauses(): void
    {
        $service = $this->service('unused', 0, new ImageProcessingLimits(maxInputBytes: 3));
        $body = Utils::streamFor('too-large');
        $body->seek(2);
        $restore = new \RuntimeException('Seek failed');
        $stream = FnStream::decorate($body, [
            'seek' => static function (int $offset) use ($restore): never {
                self::assertSame(2, $offset);
                throw $restore;
            },
        ]);

        try {
            $service->compress($stream);
            self::fail('Expected both reading and restoration to fail.');
        } catch (CompressionStreamPositionRestoreException $failure) {
            self::assertSame($restore, $failure->getPrevious());
            self::assertInstanceOf(CompressionException::class, $failure->readFailure);
            self::assertSame('Image source exceeds the input byte limit.', $failure->readFailure->getMessage());
            self::assertInstanceOf(StreamSizeLimitException::class, $failure->readFailure->getPrevious());
        }
    }

    public function testTheOriginalFacadeFailureIsNotWrappedAgain(): void
    {
        $service = $this->service('unused', 0);
        foreach ([new CompressionException('source'), new CompressionStreamException('read')] as $cause) {
            $stream = FnStream::decorate(Utils::streamFor('bytes'), [
                'read' => static fn (): never => throw $cause,
            ]);

            try {
                $service->compress($stream);
                self::fail('Expected the original image exception.');
            } catch (\RuntimeException $failure) {
                self::assertSame($cause, $failure);
            }
        }
    }

    public function testOversizedStringIsRejectedBeforeDetection(): void
    {
        $service = $this->service('unused', 0, new ImageProcessingLimits(maxInputBytes: 3));
        try {
            $service->compress('too-large');
            self::fail('Expected input limit failure.');
        } catch (CompressionException $error) {
            self::assertSame('Image source exceeds the input byte limit.', $error->getMessage());
            self::assertNull($error->getPrevious());
        }
    }

    private function service(
        string $expected,
        int $detections,
        ImageProcessingLimits $limits = new ImageProcessingLimits(),
    ): ImageCompressor {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->exactly($detections))->method('detectMimeType')->willReturnCallback(
            static function (string|StreamInterface $content) use ($expected): MimeType {
                self::assertSame($expected, $content);

                return new MimeType('image/jpeg');
            },
        );
        $handler = $this->createMock(ImageCompressorInterface::class);
        $handler->method('supports')->willReturnCallback(static fn (string $mime): bool => $mime === 'image/jpeg');
        $handler->expects($detections === 0 ? $this->never() : $this->once())->method('compress')->willReturnCallback(
            static function (string|StreamInterface $source, ?\Componenta\Image\Compressor\ImageCompressionOptions $options = null) use ($expected): CompressedImage {
                self::assertSame($expected, $source);

                return new CompressedImage('result', 'image/jpeg', 'jpg');
            },
        );
        $service = new ImageCompressor(detector: $detector, limits: $limits);
        $service->addCompressor($handler);

        return $service;
    }

    private function stream(string $bytes, bool $seekable, int $position): StreamInterface
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('isReadable')->willReturn(true);
        $stream->method('isSeekable')->willReturn($seekable);
        $stream->method('tell')->willReturnCallback(static function () use (&$position): int {
            return $position;
        });
        $stream->method('rewind')->willReturnCallback(static function () use (&$position): void {
            $position = 0;
        });
        $stream->method('seek')->willReturnCallback(static function (int $offset) use (&$position): void {
            $position = $offset;
        });
        $stream->method('eof')->willReturnCallback(static function () use (&$position, $bytes): bool {
            return $position >= strlen($bytes);
        });
        $stream->method('read')->willReturnCallback(static function (int $length) use (&$position, $bytes): string {
            $chunk = substr($bytes, $position, $length);
            $position += strlen($chunk);

            return $chunk;
        });
        return $stream;
    }
}
