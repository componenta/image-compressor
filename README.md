# Componenta Image Compressor

[Русский](README.ru.md)

Re-encode still raster images without changing their format. To change the format, use [Image Converter](https://github.com/componenta/image-converter).

## Installation

```sh
composer require componenta/image-compressor
```

Requires PHP 8.4 or later within PHP 8.x, the `gd` and `exif` extensions, and the required GD codecs. Dependencies: Componenta Config 4 and MIME Type Detector 2.

Documentation for version 2.x. [Upgrade guide](UPGRADE.md).

Public classes live in `Componenta\Image\Compressor`; codecs in `Componenta\Image\Compressor\Codec`, contracts in `Componenta\Image\Compressor\Contract`, exceptions in `Componenta\Image\Compressor\Exception`, and factories in `Componenta\Image\Compressor\Factory`.

## Quick start

```php
use Componenta\Detector\FinfoDetector;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressionOptions;

$compressor = new ImageCompressor(new FinfoDetector(), [
    new GdJpegCompressor(),
    new GdPngCompressor(),
    new GdWebPCompressor(),
    new GdAvifCompressor(),
]);

$image = $compressor->compressFile(
    'photo.jpg',
    new ImageCompressionOptions(quality: 85, onlyIfSmaller: true),
);

file_put_contents('compressed.jpg', $image->content);
```

`compressFile()` accepts a local file path; `compress()` accepts image bytes or a PSR-7 stream. The orchestrator detects the MIME type from the content and selects a registered codec.

## Supported formats

| Format | Codec | Default |
| --- | --- | --- |
| JPEG | `GdJpegCompressor` | `quality: 82` |
| PNG | `GdPngCompressor` | `compressionLevel: 6` |
| WebP | `GdWebPCompressor` | `quality: 80` |
| AVIF | `GdAvifCompressor` | `quality: 80` |

Each built-in codec accepts only its own format, including recognized MIME aliases such as `image/pjpeg` for JPEG and `image/x-png` for PNG.

## Public API

### `ImageCompressor`

Public method and property signatures:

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
public function compressFile(
    string $path,
    ?ImageCompressionOptions $options = null,
): CompressedImage;
public function canCompress(string|StreamInterface $source): bool;
public function addCompressor(ImageCompressorInterface $compressor): void;
```

`addCompressor()` appends a codec. The first registered codec whose `supports()` returns `true` is selected.

`canCompress()` is a preflight check, for example when enabling an operation in a user interface. It reads bytes or a stream, detects the MIME type, and checks whether a registered compressor supports the source. It returns `false` if no suitable codec is available, the source cannot be read or detected, or the input byte limit is exceeded. Non-seekable streams are not consumed. A positive result does not guarantee success: image dimensions, integrity, options and output limits are checked during processing.

`supports()` is a codec-level check for a known source MIME type. For example, `$codec->supports('image/jpeg')` checks format support and required GD codec availability without reading image data. The orchestrator calls `supports()` itself when selecting a codec.

Do not call `canCompress()` routinely before `compress()` or `compressFile()`; the operation performs its own checks. A preflight duplicates source reading and MIME detection.

`compressFile()` reads a local regular file within `maxInputBytes`, closes it and returns `CompressedImage` without modifying the source. URLs, stream wrappers and special files are unsupported; symlinks to regular files are allowed. The caller is responsible for path authorization.

### Direct codec use

Use a codec directly when the format is known:

```php
$source = file_get_contents('photo.jpg');
if ($source === false) {
    throw new \RuntimeException('Unable to read image.');
}

$codec = new GdJpegCompressor(defaultQuality: 85);
if ($codec->supports('image/jpeg')) {
    $image = $codec->compress($source);
}
```

All built-in codecs implement `ImageCompressorInterface`. Set constructor defaults with `defaultQuality` for JPEG, WebP and AVIF or `defaultCompressionLevel` for PNG. All codecs accept `limits`.

### `ImageCompressionOptions`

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

Create a result with `new CompressedImage($content, $mimeType, $extension)`. All properties are read-only. Content must be nonempty; the MIME type must be a concrete image type without parameters; the extension must be valid and match known types. Unknown types may use a valid custom extension. MIME type and extension are normalized to lowercase. Metadata validation does not validate bytes or authorize a storage path.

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

Catch failures by their interfaces; the categories are independent.

| Interface | Cause |
| --- | --- |
| `CompressionExceptionInterface` | Unsupported formats or options, invalid images, exceeded limits, compression or configuration failures. |
| `CompressionFileExceptionInterface` | File access, invalid paths or file I/O failures in `compressFile()`. |
| `CompressionStreamExceptionInterface` | Failure reading or positioning a caller-owned stream. |

File failures are represented by `CompressionFileUnavailableException` (unresolvable or inaccessible file), `CompressionInvalidFileException` (invalid path or file type), and `CompressionFileReadException` (opening, reading or closing failure). PHP cannot always distinguish absence from denied access during path resolution. Exceeding the file input byte limit is a compression error, not a file I/O failure.

`CompressionConfigurationException` implements `CompressionExceptionInterface` and extends `InvalidArgumentException`. `CompressionStreamPositionRestoreExceptionInterface` extends `CompressionStreamExceptionInterface`: the stream position is no longer guaranteed, the original read failure is available in `readFailure`, and the restoration failure through `getPrevious()`. Unlike ordinary read failures, this failure is not suppressed by `canCompress()`.

```php
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;

try {
    $image = $compressor->compressFile('photo.jpg');
} catch (CompressionFileExceptionInterface $error) {
    // Source access failure.
} catch (CompressionExceptionInterface $error) {
    // Compression failure.
}
```

## Image processing behavior

- Built-in codecs process still images only. GIF, APNG, animated WebP and AVIF sequences are unsupported. Structural checks are not complete image validation.
- JPEG EXIF orientation is applied during re-encoding.
- Metadata, ICC profiles, HDR and original bit depth are not guaranteed to be preserved. Trailing data beyond the JPEG end marker or WebP container is discarded during re-encoding.
- GD uses seven-bit internal alpha precision; eight-bit PNG alpha samples may change by one. Low AVIF quality can also affect transparency precision.
- 16-bit PNGs are rejected because GD cannot preserve their bit depth. PNG palettes and transparency color keys are retained where supported by GD.
- AVIF with non-identity primary-image display transforms (rotation, reflection, cropping or non-square pixels) is rejected. AVIF with movie tracks requires the `avif` major brand.

**AVIF in long-lived workers.** Some libgd builds have a [native memory leak during AVIF encoding](https://github.com/libgd/libgd/pull/832). Use a patched build; until then, omit AVIF encoding or run it in isolated, resource-limited processes with a bounded lifetime.

## Custom codecs

Implement `ImageCompressorInterface`:

```php
interface ImageCompressorInterface
{
    /**
     * @throws CompressionExceptionInterface
     * @throws CompressionStreamExceptionInterface
     */
    public function compress(
        string|StreamInterface $source,
        ?ImageCompressionOptions $options = null,
    ): CompressedImage;

    public function supports(string $mimeType): bool;
}
```

Pass the codec to the constructor or call `addCompressor($codec)`. When invoked through the orchestrator, it receives raw bytes rather than the original stream. It must preserve the source format, reject unsupported options and ensure valid output, geometry limits and safe decoding.

## Container integration

The `Componenta\Image\Compressor\ImageCompressorConfigProvider` config provider registers `ImageCompressor` and the four built-in codecs. After loading the configuration, resolve the service from a PSR-11 container:

```php
$compressor = $container->get(ImageCompressor::class);
```

Register `ImageCompressionLimits::class` to configure default factory limits, and `MimeTypeDetectorInterface::class` to replace the default `FinfoDetector`. Overridden codecs retain their own settings.

## License

[MIT](LICENSE).
