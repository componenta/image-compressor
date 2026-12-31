<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Exception\CompressionException;

$root = dirname(__DIR__, 2);
require $root . '/vendor/composer/ClassLoader.php';
$loader = new Composer\Autoload\ClassLoader();
$loader->addPsr4('Componenta\\Image\\Compressor\\', $root . '/src');
$loader->addPsr4('Componenta\\Image\\Processing\\', $argv[1]);
$loader->register();

if (class_exists(Componenta\Image\Gd\GdCodecOptions::class)) {
    throw new RuntimeException('The optional GD package is not isolated.');
}

$codec = new GdJpegCompressor();
if ($codec->supports('image/jpeg')) {
    throw new RuntimeException('Codec support must be false without the optional GD package.');
}
try {
    $codec->compress('source');
    throw new RuntimeException('Compression must fail without the optional GD package.');
} catch (CompressionException $error) {
    if ($error->getMessage() !== 'GD image processor is not installed.') {
        throw $error;
    }
}

echo "ok\n";
