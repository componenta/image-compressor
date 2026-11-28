<?php

declare(strict_types=1);

use Componenta\Detector\FinfoDetector;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressor;

if (count($argv) !== 5) {
    throw new InvalidArgumentException('Usage: jpeg-profile.php AUTOLOAD FIXTURE VERSION MODE');
}
[, $autoload, $path, $version, $mode] = $argv;
require $autoload;
$modern = class_exists(ImageCompressor::class);
$serviceClass = $modern ? ImageCompressor::class : \Componenta\Image\ImageCompressor::class;
$codecClass = $modern ? GdJpegCompressor::class : \Componenta\Image\GdJpegCompressor::class;
$optionsClass = $modern ? ImageCompressionOptions::class : \Componenta\Image\ImageCompressionOptions::class;
$file = (new ReflectionClass($serviceClass))->getFileName();
$actualVersion = is_string($file) && str_contains($file, '/.regression-baseline/') ? 'reference' : 'v2';
if ($actualVersion !== $version) {
    throw new RuntimeException('Unexpected profiling library: ' . $file);
}
$raw = file_get_contents($path);
if (!is_string($raw)) {
    throw new RuntimeException('Unable to read JPEG fixture.');
}
$codec = new $codecClass();
$options = new $optionsClass(quality: 80);
$detector = new FinfoDetector();
$service = new $serviceClass(detector: $detector, compressors: [$codec]);

// Separate process for each mode to avoid warming a codec in one measurement
// before another. All setup, validation and hashing are outside timed regions.
$timings = [];
$repeat = $mode === 'detect' ? 100 : 1;
switch ($mode) {
    case 'detect':
        $start = hrtime(true);
        for ($index = 0; $index < $repeat; ++$index) {
            $mime = $detector->detectMimeType($raw);
        }
        $timings['detect'] = (hrtime(true) - $start) / $repeat / 1e6;
        if ($mime?->value !== 'image/jpeg') {
            throw new RuntimeException('Unexpected source MIME type.');
        }
        break;
    case 'codec':
    case 'service':
        $start = hrtime(true);
        $result = $mode === 'codec' ? $codec->compress($raw, $options) : $service->compress($raw, $options);
        $timings[$mode] = (hrtime(true) - $start) / 1e6;
        $encoded = $result->content;
        break;
    case 'native':
        $start = hrtime(true);
        $header = getimagesizefromstring($raw);
        $timings['header'] = (hrtime(true) - $start) / 1e6;
        $start = hrtime(true);
        $image = imagecreatefromstring($raw);
        $timings['decode'] = (hrtime(true) - $start) / 1e6;
        if ($header === false || !$image instanceof GdImage) {
            throw new RuntimeException('Invalid native JPEG fixture.');
        }
        ob_start();
        try {
            $start = hrtime(true);
            $success = imagejpeg($image, null, 80);
            $timings['encode'] = (hrtime(true) - $start) / 1e6;
            $encoded = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!$success || !is_string($encoded)) {
            throw new RuntimeException('Native JPEG encoding failed.');
        }
        break;
    default:
        throw new InvalidArgumentException('Unknown profiling mode.');
}

if (isset($encoded)) {
    $input = getimagesizefromstring($raw);
    $output = getimagesizefromstring($encoded);
    if ($input === false || $output === false || $input[0] !== $output[0] || $input[1] !== $output[1]) {
        throw new RuntimeException('Unexpected profiled output geometry.');
    }
}
echo json_encode([
    'case' => basename($path),
    'version' => $version,
    'mode' => $mode,
    'timings_ms' => $timings,
    'output_sha256' => isset($encoded) ? hash('sha256', $encoded) : null,
], JSON_THROW_ON_ERROR), PHP_EOL;
