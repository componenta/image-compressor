# Componenta Image Compressor

[Русский](README.ru.md)

Re-encode still raster images without changing their format. To change the format, use [Image Converter](https://github.com/componenta/image-converter).

## Installation

```sh
composer require componenta/image-compressor
```

Requires PHP 8.4 or later within PHP 8.x, the `gd` and `exif` extensions, and a GD build with the required formats. Composer dependencies include Componenta Config 4 and MIME Type Detector 2.

Documentation for version 2.x. [Upgrade guide](UPGRADE.md).

## Quick start

```php
use Componenta\Detector\FinfoDetector;
use Componenta\Image\GdAvifCompressor;
use Componenta\Image\GdJpegCompressor;
use Componenta\Image\GdPngCompressor;
use Componenta\Image\GdWebPCompressor;
use Componenta\Image\${name};
use Componenta\Image\${opt};

$compressor = new ImageCompressor(new FinfoDetector(), [
    new GdJpegCompressor(),
    new GdPngCompressor(),
    new GdWebPCompressor(),
    new GdAvifCompressor(),
]);

$source = file_get_contents('photo.jpg');
if ($source === false) {
    throw new \RuntimeException('Unable to read image.');
}

$image = $compressor->compress(
    $source,
    new ImageCompressionOptions(quality: 85, onlyIfSmaller: true),
);

file_put_contents('compressed.jpg', $image->content);
```

Pass raw image bytes or a PSR-7 stream (`Psr\Http\Message\StreamInterface`), not a file path. The orchestrator detects the source MIME type and selects a registered codec. When constructing `ImageCompressor` directly, only explicitly registered codecs are used.

## Supported formats

| Format | Codec | Default |
| --- | --- | --- |
| JPEG | `GdJpegCompressor` | `quality: 82` |
| PNG | `GdPngCompressor` | `compressionLevel: 6` |
| WebP | `GdWebPCompressor` | `quality: 80` |
| AVIF | `GdAvifCompressor` | `quality: 80` |

Each built-in codec accepts only its own format, including recognized MIME aliases such as `image/pjpeg` for JPEG and `image/x-png` for PNG.

Actual codec availability depends on the GD build.

## Public API

### `ImageCompressor`

```php
public function __construct(
    MimeTypeDetectorInterface $detector,
    iterable $compressors = [],
    ImageCompressionLimits $limits = new ImageCompressionLimits(),
);
public function compress(
    string|StreamInterface $source,
    ?ImageCompressionOptions $options = null,
): CompressedImage;
public function canCompress(string|StreamInterface $source): bool;
public function addCompressor(ImageCompressorInterface $compressor): void;
```

`addCompressor()` appends a codec. The first registered codec whose `supports()` returns `true` is selected.

`canCompress()` checks routing and the input byte limit, not full image validity or successful processing.

### Direct codec use

Use a codec directly when the format is known:

```php
$codec = new GdJpegCompressor(defaultQuality: 85);
if ($codec->supports('image/jpeg')) {
    $image = $codec->compress($source);
}
```

All built-in codecs implement `ImageCompressorInterface`. `supports(string $mimeType): bool` checks source MIME support and required GD codec availability. Set constructor defaults with `defaultQuality` for JPEG, WebP and AVIF or `defaultCompressionLevel` for PNG. All codecs accept `limits`.

### `ImageCompressionOptions`

Immutable operation settings.

| Parameter | Formats | Value |
| --- | --- | --- |
| `quality` | JPEG, WebP, AVIF | `int`, 0–100. Encoding quality. |
| `compressionLevel` | PNG | `int`, 0–9. Compression effort, not image quality. |
| `avifSpeed` | AVIF | `int`, 0–10. Lower values favor compression over speed. |
| `onlyIfSmaller` | All | `bool`, defaults to `false`. Return original bytes if successful re-encoding does not reduce size. |

Numeric options default to `null`, which uses the codec's defaults; GD selects the default AVIF speed. Unsupported settings and out-of-range values are rejected.

With `onlyIfSmaller: true`, encoding is attempted first. Exceeding the output limit still fails, even if the original fits. Returning the original may retain metadata and trailing data; do not enable this option when uploads must be re-encoded. Without it, a smaller result is not guaranteed.

### `CompressedImage`

| Property | Value |
| --- | --- |
| `content: string` | Result bytes. |
| `mimeType: string` | MIME type, e.g. `image/webp`. |
| `extension: string` | Extension without a leading dot, e.g. `webp`. |
| `size: int` | Size in bytes. |

All properties are read-only. Construction validates nonempty content, a concrete image MIME type without parameters, and extension compatibility for known types. Custom types outside the default MIME catalog may use a valid custom extension. These checks do not validate the encoded bytes or authorize a storage path.

## Streams and resource limits

Seekable streams are read from the beginning and their original position is restored on success or failure. Non-seekable streams are consumed once from the current position; `canCompress()` returns `false` without reading them.

Immutable `ImageCompressionLimits` defaults:

| Parameter | Default |
| --- | ---: |
| `maxInputBytes` | 33,554,432 (32 MiB) |
| `maxOutputBytes` | 67,108,864 (64 MiB) |
| `maxPixels` | 16,000,000 |
| `maxWidth` | 8,192 |
| `maxHeight` | 8,192 |

All limits must be positive. The orchestrator enforces input and output byte limits; codecs enforce geometry and their own byte limits. Pass the same limits object to both when constructing manually:

```php
$limits = new ImageCompressionLimits(maxInputBytes: 8 * 1024 * 1024);
$compressor = new ImageCompressor(
    new FinfoDetector(),
    [new GdJpegCompressor(limits: $limits)],
    limits: $limits,
);
```

Limits are not absolute bounds on native memory or processing time. For untrusted uploads, use input validation, process isolation and resource limits.

## Errors

- `CompressionException` — read failures, unsupported formats or options, invalid images, exceeded limits and processing failures.
- `CompressionStreamPositionRestoreException` — stream position could not be restored; a subtype of the above, also possible from `canCompress()`. The original read failure is available in `readFailure` and the restoration error through `getPrevious()`.
- `InvalidArgumentException` — invalid resource limits.

## Image processing behavior

- Only still images are supported. GIF, animated PNG (APNG), animated WebP and AVIF sequences are unsupported. Malformed containers are rejected; the checks are not full image validation.
- JPEG EXIF orientation is applied during re-encoding.
- Preservation of metadata, ICC profiles, HDR and original bit depth is not guaranteed. Trailing data outside JPEG and WebP containers is accepted and discarded during re-encoding.
- GD uses seven-bit internal alpha precision; eight-bit PNG alpha samples may change by one. Low AVIF quality can also affect transparency precision.
- 16-bit PNGs are rejected because GD cannot preserve their bit depth. PNG palettes and transparency color keys are retained where supported by GD.
- AVIF with non-identity primary-image display transforms (rotation, reflection, cropping or non-square pixels) is rejected. AVIF with movie tracks requires the `avif` major brand.

**AVIF in long-lived workers.** Some libgd builds have a [native memory leak during AVIF encoding](https://github.com/libgd/libgd/pull/832). Use a patched build; until then, omit AVIF encoding or run it in isolated, resource-limited processes with a bounded lifetime.

## Custom codecs

Implement `ImageCompressorInterface`:

```php
interface ImageCompressorInterface
{
    public function compress(
        string|StreamInterface $source,
        ?ImageCompressionOptions $options = null,
    ): CompressedImage;

    public function supports(string $mimeType): bool;
}
```

Pass the codec to the constructor or call `addCompressor($codec)`. When invoked through the orchestrator, it receives raw bytes rather than the original stream. It must preserve the source format, reject unsupported options and ensure valid output, geometry limits and safe decoding.

## Container integration

The `Componenta\Image\ImageCompressorConfigProvider` config provider registers `ImageCompressor` and the four built-in codecs. After loading the configuration, resolve the service from a PSR-11 container:

```php
$compressor = $container->get(ImageCompressor::class);
```

Register `ImageCompressionLimits::class` in the container to configure the orchestrator and codecs created by the default factories. Independently overridden codecs retain their own settings. A registered `MimeTypeDetectorInterface` is used if present; otherwise the factories use `FinfoDetector`.

## License

[MIT](LICENSE).
