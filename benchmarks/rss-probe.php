<?php

declare(strict_types=1);

use Componenta\Detector\FinfoDetector;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressionOptions;

if (($argv[1] ?? '') === 'fixture') {
    [, , $path, $format, $width, $height] = $argv;
    $image = imagecreatetruecolor((int) $width, (int) $height);
    if ($image === false) {
        throw new RuntimeException('Unable to allocate benchmark fixture.');
    }
    for ($y = 0; $y < (int) $height; $y += 32) {
        for ($x = 0; $x < (int) $width; $x += 32) {
            $color = imagecolorallocate($image, $x % 251, $y % 253, ($x + $y) % 255);
            imagefilledrectangle($image, $x, $y, $x + 31, $y + 31, $color);
        }
    }
    $ok = match ($format) {
        'jpeg', 'jpeg-exif' => imagejpeg($image, $path, 90),
        'png' => imagepng($image, $path, 6),
        'webp' => imagewebp($image, $path, 90),
        'avif' => imageavif($image, $path, 90),
        default => throw new InvalidArgumentException('Unknown fixture format.'),
    };
    if (!$ok || !is_file($path) || filesize($path) === 0) {
        throw new RuntimeException('Unable to encode benchmark fixture.');
    }

    if ($format === 'jpeg-exif') {
        // Orientation 1 keeps the expected dimensions identical in both versions.
        // A genuine EXIF APP1 segment activates the metadata-reading path.
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Unable to read JPEG fixture.');
        }
        $exif = "Exif\0\0II" . pack('vVvvvVv', 42, 8, 1, 0x112, 3, 1, 1)
            . "\0\0" . pack('V', 0);
        $bytes = substr($bytes, 0, 2) . "\xff\xe1" . pack('n', strlen($exif) + 2)
            . $exif . substr($bytes, 2);
        if (file_put_contents($path, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Unable to write EXIF fixture.');
        }
        $metadata = exif_read_data($path, 'IFD0', true, false);
        if (($metadata['IFD0']['Orientation'] ?? null) !== 1) {
            throw new RuntimeException('EXIF benchmark fixture is invalid.');
        }
    }

    exit(0);
}

if (($argv[1] ?? '') !== 'run' || count($argv) !== 6) {
    throw new InvalidArgumentException('Usage: rss-probe.php run AUTOLOAD FIXTURE TARGET VERSION');
}
[, , $autoload, $path, $target, $version] = $argv;
require $autoload;

$current = class_exists(ImageCompressor::class);
$serviceClass = $current ? ImageCompressor::class : \Componenta\Image\ImageCompressor::class;
$optionsClass = $current ? ImageCompressionOptions::class : \Componenta\Image\ImageCompressionOptions::class;
$jpegClass = $current ? GdJpegCompressor::class : \Componenta\Image\GdJpegCompressor::class;
$pngClass = $current ? GdPngCompressor::class : \Componenta\Image\GdPngCompressor::class;
$webpClass = $current ? GdWebPCompressor::class : \Componenta\Image\GdWebPCompressor::class;
$avifClass = $current ? GdAvifCompressor::class : \Componenta\Image\GdAvifCompressor::class;
$file = (new ReflectionClass($serviceClass))->getFileName();
$baseline = is_string($file) && str_contains($file, '/.benchmark-baseline/');
$actualVersion = match (true) {
    $baseline => 'v1',
    is_string($file) && str_contains($file, '/.regression-baseline/') => 'reference',
    default => 'v2',
};
if ($actualVersion !== $version) {
    throw new RuntimeException('Wrong library resolved for RSS measurement: ' . $file);
}

$source = file_get_contents($path);
if ($source === false) {
    throw new RuntimeException('Unable to read fixture.');
}
$service = new $serviceClass(detector: new FinfoDetector(), compressors: [
    new $jpegClass(), new $pngClass(), new $webpClass(), new $avifClass(),
]);
$cpuStart = getrusage();
$started = hrtime(true);
if ($baseline) {
    $quality = $target === 'png' ? 33 : 80;
    $result = $service->compress($source, new $optionsClass(quality: $quality));
} else {
    $options = $target === 'png'
        ? new $optionsClass(compressionLevel: 6)
        : new $optionsClass(quality: 80);
    $result = $service->compress($source, $options);
}
$elapsed = (hrtime(true) - $started) / 1e6;
$usage = getrusage();
$cpuMs = ($usage['ru_utime.tv_sec'] - $cpuStart['ru_utime.tv_sec']
    + $usage['ru_stime.tv_sec'] - $cpuStart['ru_stime.tv_sec']) * 1000.0
    + ($usage['ru_utime.tv_usec'] - $cpuStart['ru_utime.tv_usec']
    + $usage['ru_stime.tv_usec'] - $cpuStart['ru_stime.tv_usec']) / 1000.0;
$affinity = null;
if (is_readable('/proc/self/status')) {
    $status = file_get_contents('/proc/self/status');
    if (is_string($status) && preg_match('/^Cpus_allowed_list:\s*(.+)$/m', $status, $matches) === 1) {
        $affinity = trim($matches[1]);
    }
}
$output = getimagesizefromstring($result->content);
$input = getimagesizefromstring($source);
if ($input === false || $output === false || $output[0] !== $input[0]
    || $output[1] !== $input[1] || $output['mime'] !== 'image/' . $target) {
    throw new RuntimeException('Unexpected image dimensions or format.');
}
echo json_encode([
    'version' => $version,
    'case' => basename($path) . '->' . $target,
    'time_ms' => round($elapsed, 3),
    'cpu_ms' => round($cpuMs, 3),
    'cpu_affinity' => $affinity,
    'peak_rss_kib' => $usage['ru_maxrss'],
    'php_peak_bytes' => memory_get_peak_usage(true),
    'output_bytes' => $result->size,
    'output_sha256' => hash('sha256', $result->content),
], JSON_THROW_ON_ERROR), PHP_EOL;
