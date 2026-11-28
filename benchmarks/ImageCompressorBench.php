<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Benchmarks;

use Componenta\Detector\FinfoDetector;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressionOptions;
use GuzzleHttp\Psr7\Utils;
use PhpBench\Attributes as Bench;

#[Bench\BeforeMethods('setUp')]
#[Bench\ParamProviders('cases')]
#[Bench\Revs(1)]
#[Bench\Iterations(3)]
final class ImageCompressorBench
{
    private object $service;
    /** @var class-string */
    private string $optionsClass;
    private string $source;
    private bool $baseline = false;

    /** @param array{source: string, target: string, width: int, height: int, stream: bool} $params */
    public function setUp(array $params): void
    {
        $current = class_exists(ImageCompressor::class);
        $serviceClass = $current ? ImageCompressor::class : \Componenta\Image\ImageCompressor::class;
        $optionsClass = $current ? ImageCompressionOptions::class : \Componenta\Image\ImageCompressionOptions::class;
        $jpegClass = $current ? GdJpegCompressor::class : \Componenta\Image\GdJpegCompressor::class;
        $pngClass = $current ? GdPngCompressor::class : \Componenta\Image\GdPngCompressor::class;
        $webpClass = $current ? GdWebPCompressor::class : \Componenta\Image\GdWebPCompressor::class;
        $avifClass = $current ? GdAvifCompressor::class : \Componenta\Image\GdAvifCompressor::class;
        $this->optionsClass = $optionsClass;
        $file = (new \ReflectionClass($serviceClass))->getFileName();
        $this->baseline = is_string($file) && str_contains($file, '/.benchmark-baseline/');
        if ($this->baseline !== (getenv('IMAGE_BENCH_BASELINE') === '1')) {
            throw new \RuntimeException('Benchmark resolved the wrong library version: ' . $file);
        }
        $image = imagecreatetruecolor($params['width'], $params['height']);
        if ($image === false) {
            throw new \RuntimeException('Unable to allocate fixture.');
        }
        for ($y = 0; $y < $params['height']; $y += 32) {
            for ($x = 0; $x < $params['width']; $x += 32) {
                $color = imagecolorallocate($image, $x % 251, $y % 253, ($x + $y) % 255);
                imagefilledrectangle($image, $x, $y, $x + 31, $y + 31, $color);
            }
        }
        ob_start();
        try {
            $ok = match ($params['source']) {
                'jpeg' => imagejpeg($image, null, 90),
                'png' => imagepng($image, null, 6),
                'webp' => imagewebp($image, null, 90),
                'avif' => imageavif($image, null, 90),
                'bmp' => imagebmp($image),
            };
            $source = ob_get_contents();
            if (!$ok || !is_string($source) || $source === '') {
                throw new \RuntimeException('Unable to encode fixture.');
            }
            $this->source = $source;
        } finally {
            ob_end_clean();
        }
        $this->service = new $serviceClass(detector: new FinfoDetector(), compressors: [
            new $jpegClass(), new $pngClass(), new $webpClass(), new $avifClass(),
        ]);
    }

    /** @param array{source: string, target: string, width: int, height: int, stream: bool} $params */
    public function benchProcess(array $params): void
    {
        $source = $params['stream'] ? Utils::streamFor($this->source) : $this->source;
        $optionsClass = $this->optionsClass;
        if ($this->baseline) {
            // v1 maps quality=33 to PNG compression level 6.
            $quality = $params['target'] === 'png' ? 33 : 80;
            $this->service->compress($source, new $optionsClass(quality: $quality));
            return;
        }
        $options = $params['target'] === 'png'
            ? new $optionsClass(compressionLevel: 6)
            : new $optionsClass(quality: 80);
        $this->service->compress($source, $options);
    }

    /** @return iterable<string, array{source: string, target: string, width: int, height: int, stream: bool}> */
    public function cases(): iterable
    {
        $pairs = [['jpeg', 'jpeg'], ['png', 'png'], ['webp', 'webp'], ['avif', 'avif']];
        $compare = getenv('IMAGE_BENCH_COMPARE') === '1';
        foreach ($pairs as [$source, $target]) {

            foreach ([[1000, 1000], [2000, 2000], [4000, 3000]] as [$width, $height]) {
                if ($compare && $width === 4000 && !in_array($target, ['jpeg', 'png'], true)) {
                    continue;
                }
                foreach ([false, true] as $stream) {
                    if ($compare && $stream && $width !== 1000) {
                        continue;
                    }
                    yield sprintf('%s-%s-%dx%d-%s', $source, $target, $width, $height, $stream ? 'stream' : 'bytes') => [
                        'source' => $source, 'target' => $target,
                        'width' => $width, 'height' => $height, 'stream' => $stream,
                    ];
                }
            }
        }
    }
}
