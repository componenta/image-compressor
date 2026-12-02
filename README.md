# Componenta Image Compressor

[Русский](README.ru.md)

Re-encode still raster images without changing their format. To change the format, use [Image Converter](https://github.com/componenta/image-converter).

## Installation

```sh
composer require componenta/image-compressor componenta/gd-image-processor
```

Requires PHP 8.4 or later within PHP 8.x. GD and EXIF are required only when the optional GD implementation is installed. Dependencies: Componenta Config 4, [Componenta File Reader 1](https://github.com/componenta/file-reader), [Componenta Stream Reader 1](https://github.com/componenta/stream-reader) and MIME Type Detector 3.

Documentation for version 2.x. [Upgrade guide](UPGRADE.md).

Namespace: `Componenta\Image\Compressor`.

The built-in GD codecs use [componenta/gd-image-processor](https://github.com/componenta/gd-image-processor), installed explicitly when using the built-in codecs. Install only `componenta/image-compressor` for custom codecs without GD. Without the GD implementation, the default factory registers no built-in codecs and their direct operations fail with a compression exception. The independent processing contract is provided by [componenta/image-processing](https://github.com/componenta/image-processing).

## Quick start

```php
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressionOptions;

$compressor = ImageCompressor::createDefault();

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

### [`ImageCompressor`](src/ImageCompressor.php)

Selects the first registered compressor supporting the source format.

#### `__construct()`

`__construct(iterable $compressors = [], MimeTypeDetectorInterface $detector = new FinfoDetector(), ImageProcessingLimits $limits = new ImageProcessingLimits())`

Creates the service with the supplied codecs.

| Argument | Description |
| --- | --- |
| `$compressors` | `ImageCompressorInterface` codecs in selection order. Empty by default. |
| `$detector` | Detects the source image MIME type. Defaults to `FinfoDetector`. |
| `$limits` | Input and output byte limits; defaults to the standard limits. |

#### `createDefault()`

`createDefault(MimeTypeDetectorInterface $detector = new FinfoDetector(), ImageProcessingLimits $limits = new ImageProcessingLimits()): self`

Static factory creates an instance with all built-in codecs available in the installed GD build. The ordinary constructor defaults to an empty registry.

| Argument | Description |
| --- | --- |
| `$detector` | MIME detector; defaults to `FinfoDetector`. |
| `$limits` | Limits shared by the orchestrator and all created codecs. |

**Returns:** `ImageCompressor`.

#### `compress()`

`compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage`

Re-encodes an image without changing its format.

| Argument | Description |
| --- | --- |
| `$source` | Image bytes or a PSR-7 stream. Not a file path. |
| `$options` | Operation settings. `null` uses codec defaults. |

**Returns:** `CompressedImage` — result bytes and metadata.

**Exceptions:** `CompressionExceptionInterface`, `CompressionStreamExceptionInterface`.

#### `compressFile()`

`compressFile(string $path, ?ImageCompressionOptions $options = null): CompressedImage`

Compresses an image from a local file without modifying it.

| Argument | Description |
| --- | --- |
| `$path` | Path to a regular local file. URLs and stream wrappers are unsupported. |
| `$options` | Operation settings. `null` uses codec defaults. |

**Returns:** `CompressedImage` — result bytes and metadata.

**Exceptions:** `CompressionExceptionInterface`, `CompressionFileExceptionInterface`.

Reading is bounded by `maxInputBytes`. Symlinks to regular files are allowed. The application must authorize the path.

#### `canCompressFormat()`

`canCompressFormat(string $mimeType): bool`

Checks whether a registered codec supports the source MIME type. Does not read image data, invoke the MIME detector or process an image.

| Argument | Description |
| --- | --- |
| `$mimeType` | Source image MIME type without parameters, e.g. `image/jpeg`. Case-insensitive; known aliases are supported by codecs. |

**Returns:** `true` if a suitable registered codec supports the source format; otherwise `false`. Invalid MIME types, MIME wildcards and parameterized values return `false`.

With built-in codecs, the check also reflects native codec availability. Use it to select formats without reading image data.

#### `canCompress()`

`canCompress(string|StreamInterface $source): bool`

Checks whether a suitable compressor is available.

| Argument | Description |
| --- | --- |
| `$source` | Image bytes or a PSR-7 stream. Not a file path. |

**Returns:** `true` if the image MIME type is detected and a suitable compressor is registered. `false` for unavailable formats, read or detection failures, excessive input size, or non-seekable streams.

**Exceptions:** `CompressionStreamPositionRestoreExceptionInterface`.

A positive result does not guarantee successful processing. Do not call this before every operation: `compress()` performs its own checks.

#### `canCompressFile()`

`canCompressFile(string $path): bool`

Checks whether an image from a local file can be compressed. Does not modify the file or process the image.

| Argument | Description |
| --- | --- |
| `$path` | Path to a regular local file. URLs and stream wrappers are unsupported. |

**Returns:** `true` if the file can be read within `maxInputBytes`, its MIME type detected, and a suitable codec found; otherwise `false`. Missing or inaccessible files, invalid paths, ordinary read failures, excessive input size and unsupported formats return `false`.

**Exceptions:** `CompressionFileCloseException` if closing the owned file handle fails.

Symlinks to regular files are allowed. The application must authorize the path. A positive result does not guarantee successful processing: image content, dimensions and options are checked during processing.

#### `addCompressor()`

`addCompressor(ImageCompressorInterface $compressor): void`

Appends a codec. The first matching codec is used.

| Argument | Description |
| --- | --- |
| `$compressor` | An implementation of `ImageCompressorInterface`. |

### Codecs

Built-in codecs are in `Componenta\Image\Compressor\Codec`. Use a compressor directly when the source format is known.

```php
use Componenta\Image\Compressor\Codec\GdJpegCompressor;

$codec = new GdJpegCompressor(defaultQuality: 85);
$image = $codec->compress($source);
```

Here, `$source` is image bytes or a PSR-7 stream.

Built-in codec constructor arguments:

| Argument | Type | Description |
| --- | --- | --- |
| `defaultQuality` | `int` | JPEG, WebP, AVIF: quality from 0 to 100. Defaults are listed in the format table. |
| `defaultCompressionLevel` | `int` | PNG: compression level from 0 to 9, default 6. |
| `limits` | `ImageProcessingLimits` | Resource limits; defaults to the standard limits. |
| `processor` | `?ImageProcessorInterface` | Optional processor compatible with GD encoding options; defaults to the installed GD implementation. |

**Exceptions:** `CompressionConfigurationException`.

### [`ImageCompressorInterface`](src/ImageCompressorInterface.php)

Codec contract. Implement it to add a custom format or processing strategy.

#### `compress()`

`compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage`

Compresses an image in its original format.

| Argument | Description |
| --- | --- |
| `$source` | Image bytes or a PSR-7 stream. Not a file path. |
| `$options` | Operation settings. `null` uses codec defaults. |

**Returns:** `CompressedImage` — result bytes and metadata.

**Exceptions:** `CompressionExceptionInterface`, `CompressionStreamExceptionInterface`.

#### `supports()`

`supports(string $mimeType): bool`

Checks support for a known source MIME type without reading the image. Built-in codecs also check the availability of required GD codecs.

| Argument | Description |
| --- | --- |
| `$mimeType` | Source MIME type, e.g. `image/jpeg`. |

**Returns:** `true` if the format is supported; otherwise `false`.

The orchestrator calls this method itself. It does not validate image content or size limits.

Pass a custom codec to the constructor or register it with `addCompressor()`. When called by the orchestrator it receives image bytes and is responsible for valid output, supported options and processing limits.

### [`ImageCompressionOptions`](src/ImageCompressionOptions.php)

Immutable operation settings.

| Parameter | Formats | Type / default | Description |
| --- | --- | --- | --- |
| `quality` | JPEG, WebP, AVIF | `?int` / `null` | Quality from 0 to 100. |
| `compressionLevel` | PNG | `?int` / `null` | Compression level from 0 to 9; does not change PNG encoding quality. |
| `avifSpeed` | AVIF | `?int` / `null` | Speed from 0 to 10; lower favors compression over speed. |
| `onlyIfSmaller` | All | `bool` / `false` | Return the original bytes if recompression does not reduce size. |

`null` uses codec defaults; GD selects the default AVIF speed. Invalid combinations and values are rejected.

**Exceptions:** `CompressionException`.

`onlyIfSmaller: true` does not bypass the encoding output limit. Returning original bytes preserves their metadata and trailing data. Without this option, a smaller result is not guaranteed.

### [`CompressedImage`](src/CompressedImage.php)

Operation result. All properties are read-only.

| Property | Type | Description |
| --- | --- | --- |
| `content` | `string` | Image bytes. |
| `mimeType` | `string` | MIME type, e.g. `image/webp`. |
| `extension` | `string` | Extension without a leading dot, e.g. `webp`. |
| `size` | `int` | Size in bytes. |

Construct a custom result: `new CompressedImage($content, $mimeType, $extension)`. Content must be nonempty; the image MIME type must have no parameters; the extension must be valid and match known formats. MIME type and extension are lowercased. Metadata validation does not validate image bytes.

**Exceptions:** `CompressionException`.

### [`ImageProcessingLimits`](https://github.com/componenta/image-processing/blob/main/src/ImageProcessingLimits.php)

Immutable resource limits. All values must be positive.

| Parameter | Type | Default | Description |
| --- | --- | --- | --- |
| `maxInputBytes` | `int` | `33554432` | Maximum input size (32 MiB). |
| `maxPixels` | `int` | `16000000` | Maximum pixel count. |
| `maxWidth` | `int` | `8192` | Maximum width. |
| `maxHeight` | `int` | `8192` | Maximum height. |
| `maxOutputBytes` | `int` | `67108864` | Maximum output size (64 MiB). |

Invalid limit values throw `InvalidArgumentException`.

When configuring manually, pass the same limits to the orchestrator and codecs:

```php
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;

$limits = new ImageProcessingLimits(maxInputBytes: 8 * 1024 * 1024);
$compressor = new ImageCompressor(
    [new GdJpegCompressor(limits: $limits)],
    limits: $limits,
);
```

The orchestrator limits byte size; codecs also enforce image geometry limits. These limits are not absolute memory or time bounds. Untrusted uploads require additional resource limits and input validation.

## Streams

Seekable streams are read from the beginning, and their original position is restored on success or failure. Non-seekable streams are consumed once from their current position; preflight checks do not consume them.

## Exceptions

Exceptions are in `Componenta\Image\Compressor\Exception`. Catch the relevant category by its interface.

| Interface | Description |
| --- | --- |
| `CompressionExceptionInterface` | Processing errors, unsupported formats or options, exceeded limits and invalid configuration. |
| `CompressionFileExceptionInterface` | Path and file I/O failures. |
| `CompressionStreamExceptionInterface` | Stream reading and positioning failures. |
| `CompressionStreamPositionRestoreExceptionInterface` | Failed to restore stream position. Extends the stream exception interface. |

| Concrete exception | Description |
| --- | --- |
| `CompressionException` | Operation, option or result failure. |
| `CompressionConfigurationException` | Invalid configuration. Extends `InvalidArgumentException`. |
| `CompressionFileUnavailableException` | File is missing or the path is inaccessible. |
| `CompressionInvalidFileException` | Invalid path or file type. |
| `CompressionFileReadException` | Failure opening, reading or closing a file. |
| `CompressionFileCloseException` | Closing the owned file failed; extends `CompressionFileReadException`. |
| `CompressionStreamException` | Stream read failure. |
| `CompressionStreamPositionRestoreException` | Stream position restoration failure. |

Exceeding the file size limit is a processing error, not a file I/O error. A preserved underlying cause is available through `getPrevious()`. On stream restoration or file closing failure, an earlier read failure is available in `readFailure`.

```php
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;

try {
    $image = $compressor->compressFile('photo.jpg');
} catch (CompressionFileExceptionInterface $error) {
    // Source access failure.
} catch (CompressionExceptionInterface $error) {
    // Image processing failure.
}
```

## Format limitations

- Still images only. GIF, APNG, animated WebP and AVIF sequences are unsupported.
- JPEG EXIF orientation is applied during re-encoding.
- Metadata, ICC profiles, HDR and original bit depth are not guaranteed to be preserved. Trailing data outside JPEG or WebP containers is discarded on re-encoding.
- 16-bit PNGs are unsupported.
- PNG alpha values can differ by one; low AVIF quality may also affect alpha precision.
- AVIF with non-identity primary-image display transforms (rotation, reflection, cropping or non-square pixels) is rejected. AVIF with movie tracks requires the `avif` major brand.

For long-lived workers, use a GD build with the [AVIF encoding memory leak fix](https://github.com/libgd/libgd/pull/832), or isolate AVIF encoding in separate bounded-lifetime processes.

## Container integration

The `Componenta\Image\Compressor\ImageCompressorConfigProvider` config provider registers `ImageCompressor` and the four built-in codecs. The orchestrator uses available built-in codecs and preserves custom replacements. After loading the configuration, resolve the service from a PSR-11 container:

```php
$compressor = $container->get(ImageCompressor::class);
```

Register `ImageProcessingLimits::class` to configure default factory limits, and `MimeTypeDetectorInterface::class` to replace the default `FinfoDetector`. Overridden codecs retain their own settings. All five invokable container factories accept Config 4's `ContainerValue`, compatible with the DI 6 factory ABI. Missing bindings use defaults; present bindings are checked against the expected contract, and invalid bindings (including `null`) raise `Componenta\Config\Exception\InvalidContainerValueException`. The standalone `createDefault()` method does not require a container.

## License

[MIT](LICENSE).

### Engine-independent codecs

`Codec\ProcessorCompressor::__construct(ImageProcessorInterface $processor, ImageProcessingOptions $processing, string $extension, ImageProcessingLimits $limits = new ImageProcessingLimits())` adapts any processor to the compression registry. Invalid or incompatible output extensions are rejected at construction, before processing any source. Configure exactly one allowed source MIME type equal to the target and no geometry operation. Register the codec with `ImageCompressor::addCompressor()` or pass it to the constructor. Its per-call options accept `encodingOptions: ImageEncodingOptionsInterface` and `onlyIfSmaller`; the encoding options must use the same target. The generic adapter rejects convenience quality/level/speed settings, because their meaning belongs to the engine. GD codecs also accept explicit encoding options (for example `GdEncodingOptions` with lossless WebP).

Compression with an empty codec registry fails before reading the source. Explicit engine encoding options must match the detected source format, including when using custom codecs.
