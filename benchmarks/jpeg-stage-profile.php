<?php

declare(strict_types=1);

use Componenta\Detector\FinfoDetector;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorInterface;
use Componenta\Mime\MimeType;
use Psr\Http\Message\StreamInterface;

if (count($argv) !== 4 && count($argv) !== 5) {
    throw new InvalidArgumentException('Usage: jpeg-stage-profile.php AUTOLOAD FIXTURE VERSION [single|all]');
}
[, $autoload, $path, $version] = $argv;
$composition = $argv[4] ?? 'all';
if (!in_array($composition, ['single', 'all'], true)) {
    throw new InvalidArgumentException('Unknown codec composition.');
}
require $autoload;

$file = (new ReflectionClass(ImageCompressor::class))->getFileName();
$actualVersion = is_string($file) && str_contains($file, '/.regression-baseline/') ? 'reference' : 'v2';
if ($actualVersion !== $version) {
    throw new RuntimeException('Unexpected profiling library: ' . $file);
}

final class JpegStageProfile
{
    /** @var array<string, array{wall_ms: float, cpu_ms: float, calls: int}> */
    public array $stages = [];

    private static function cpuMilliseconds(): float
    {
        $usage = getrusage();
        return ($usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']) * 1000.0
            + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1000.0;
    }

    public function measure(string $stage, callable $operation): mixed
    {
        $cpu = self::cpuMilliseconds();
        $start = hrtime(true);
        try {
            return $operation();
        } finally {
            $wall = (hrtime(true) - $start) / 1e6;
            $usedCpu = self::cpuMilliseconds() - $cpu;
            $previous = $this->stages[$stage] ?? ['wall_ms' => 0.0, 'cpu_ms' => 0.0, 'calls' => 0];
            $this->stages[$stage] = [
                'wall_ms' => $previous['wall_ms'] + $wall,
                'cpu_ms' => $previous['cpu_ms'] + $usedCpu,
                'calls' => $previous['calls'] + 1,
            ];
        }
    }
}

$raw = file_get_contents($path);
if (!is_string($raw)) {
    throw new RuntimeException('Unable to read JPEG fixture.');
}
$profile = new JpegStageProfile();
$detector = new class(new FinfoDetector(), $profile) implements MimeTypeDetectorInterface {
    public function __construct(private MimeTypeDetectorInterface $detector, private JpegStageProfile $profile) {}

    public function detectMimeType(string|StreamInterface $content): ?MimeType
    {
        return $this->profile->measure('detect', fn() => $this->detector->detectMimeType($content));
    }
};
$codec = new class(new GdJpegCompressor(), $profile) implements ImageCompressorInterface {
    public function __construct(private ImageCompressorInterface $codec, private JpegStageProfile $profile) {}

    public function supports(string $mimeType): bool
    {
        return $this->profile->measure('supports', fn() => $this->codec->supports($mimeType));
    }

    public function compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage
    {
        return $this->profile->measure('codec', fn() => $this->codec->compress($source, $options));
    }
};
$codecs = [$codec];
if ($composition === 'all') {
    // Match rss-probe.php: the three other codecs are constructed even
    // though the first registered JPEG codec handles this input.
    $codecs[] = new GdPngCompressor();
    $codecs[] = new GdWebPCompressor();
    $codecs[] = new GdAvifCompressor();
}
$service = new ImageCompressor(detector: $detector, compressors: $codecs);
$result = $profile->measure('service', fn() => $service->compress($raw, new ImageCompressionOptions(quality: 80)));
$input = getimagesizefromstring($raw);
$output = getimagesizefromstring($result->content);
if ($input === false || $output === false || $input[0] !== $output[0] || $input[1] !== $output[1]) {
    throw new RuntimeException('Unexpected profiled output geometry.');
}
foreach (['detect', 'supports', 'codec', 'service'] as $stage) {
    if (($profile->stages[$stage]['calls'] ?? 0) !== 1) {
        throw new RuntimeException('Unexpected stage invocation count: ' . $stage);
    }
}
$other = $profile->stages['service']['wall_ms'] - $profile->stages['detect']['wall_ms']
    - $profile->stages['supports']['wall_ms'] - $profile->stages['codec']['wall_ms'];
echo json_encode([
    'case' => basename($path),
    'version' => $version,
    'composition' => $composition,
    'php' => PHP_VERSION,
    'detector_version' => \Composer\InstalledVersions::getPrettyVersion('componenta/mimetype-detector'),
    'gd_version' => gd_info()['GD Version'] ?? null,
    'stages' => $profile->stages,
    'other_service_wall_ms' => $other,
    'output_sha256' => hash('sha256', $result->content),
], JSON_THROW_ON_ERROR), PHP_EOL;
