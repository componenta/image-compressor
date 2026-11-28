<?php

declare(strict_types=1);

namespace Componenta\Image\Compressor\Internal;

use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\ImageCompressionLimits;
use Componenta\Image\Compressor\ImageCompressorInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\ContainerExceptionInterface;

/** @internal Default codec composition shared by both factory entry points. */
final class DefaultCodecs
{
    /**
     * @return list<ImageCompressorInterface>
     * @throws ContainerExceptionInterface If a supplied container cannot resolve a codec.
     */
    public static function create(ImageCompressionLimits $limits, ?ContainerInterface $container = null): array
    {
        $codecs = [];
        foreach ([
            GdJpegCompressor::class,
            GdPngCompressor::class,
            GdWebPCompressor::class,
            GdAvifCompressor::class,
        ] as $class) {
            $codec = $container !== null && $container->has($class)
                ? $container->get($class)
                : new $class(limits: $limits);

            if (!$codec instanceof ImageCompressorInterface) {
                throw new \TypeError('Invalid configured image compressor: ' . $class);
            }

            // Preserve explicitly substituted codecs. Only built-in codecs are
            // filtered using their advertised GD capabilities.
            if (!$codec instanceof $class) {
                $codecs[] = $codec;
                continue;
            }
            foreach (['image/jpeg', 'image/png', 'image/webp', 'image/avif'] as $mimeType) {
                if ($codec->supports($mimeType)) {
                    $codecs[] = $codec;
                    break;
                }
            }
        }

        return $codecs;
    }
}
