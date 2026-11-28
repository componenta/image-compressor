<?php

declare(strict_types=1);

use Componenta\Config\ConfigFactory;
use Componenta\Config\Environment;
use Componenta\DI\ContainerFactory;
use Componenta\Detector\ConfigProvider as DetectorProvider;
use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Compressor\Codec\{GdAvifCompressor, GdJpegCompressor, GdPngCompressor, GdWebPCompressor};
use Componenta\Image\Compressor\ImageCompressionLimits;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorConfigProvider;
use Componenta\Image\Compressor\ImageCompressorInterface;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\Exception\CompressionException;
use Psr\Http\Message\StreamInterface;

require $argv[1];

$composition = (new ConfigFactory())->create(new Environment([]), new DetectorProvider(), new ImageCompressorConfigProvider());
$container = (new ContainerFactory())->create($composition->config, $composition->dependencies)->container;
$service = $container->get(ImageCompressor::class);
if (!$service instanceof ImageCompressor || $container->make(ImageCompressor::class) === $service
    || $container->get(ImageCompressor::class) !== $service) {
    throw new RuntimeException('DI 6 must resolve shared and fresh compressor services.');
}
foreach ([GdAvifCompressor::class, GdJpegCompressor::class, GdPngCompressor::class, GdWebPCompressor::class] as $codec) {
    if (!$container->get($codec) instanceof $codec) {
        throw new RuntimeException('Unexpected codec registration: ' . $codec);
    }
}

$detector = new class implements MimeTypeDetectorInterface {
    public function detectMimeType(string|StreamInterface $content): ?MimeType
    {
        return new MimeType('image/gif');
    }
};
$replacement = new class implements ImageCompressorInterface {
    public function supports(string $mimeType): bool { return $mimeType === 'image/gif'; }
    public function compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage
    {
        return new CompressedImage('custom', 'image/gif', 'gif');
    }
};
$override = new class($detector, $replacement) extends \Componenta\Config\ConfigProvider {
    public function __construct(private MimeTypeDetectorInterface $detector, private ImageCompressorInterface $codec) {}
    protected function getServices(): array
    {
        return ['test.detector' => $this->detector, ImageCompressionLimits::class => new ImageCompressionLimits(maxInputBytes: 5)];
    }
    protected function getAliases(): array { return [MimeTypeDetectorInterface::class => 'test.detector']; }
    protected function getFactories(): array { return [GdJpegCompressor::class => fn() => $this->codec]; }
};
$composition = (new ConfigFactory())->create(new Environment([]), new DetectorProvider(), new ImageCompressorConfigProvider(), $override);
$container = (new ContainerFactory())->create($composition->config, $composition->dependencies)->container;
$service = $container->get(ImageCompressor::class);
if ($container->get(GdJpegCompressor::class) !== $replacement || !$service->canCompressFormat('image/gif')
    || $service->compress('bytes')->content !== 'custom' || $service->canCompress('longer')) {
    throw new RuntimeException('DI 6 overrides must preserve custom detector, codec and limits.');
}
echo "Config 4 + DI 6 compressor factories passed.\n";
