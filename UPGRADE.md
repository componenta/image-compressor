# Upgrading to 2.x

- The orchestrator constructor now accepts the iterable of compressors first, followed by the MIME detector (defaults to `FinfoDetector`) and limits. Named arguments remain compatible. Use `ImageCompressor::createDefault()` for all available built-in codecs; a bare constructor still creates an empty registry.

- The package now has its own PSR-4 namespace, `Componenta\Image\Compressor`. Update imports and DI configuration: codecs move to `Componenta\Image\Compressor\Codec`, exceptions (including exception interfaces) to `Componenta\Image\Compressor\Exception`, and factories to `Componenta\Image\Compressor\Factory`. The orchestrator, codec interface, result, options, limits and config provider live directly in the package namespace. No compatibility aliases are exported.

- Require Componenta Config 4 and MIME Type Detector 3. Custom detectors return `?MimeType`, not a string. EXIF is required only by the GD implementation.
- Built-in GD codecs reject unsupported source formats, unavailable codecs, declared animation and input limits; constructor defaults are validated immediately.
- PNG options use `compressionLevel: 0..9`, not `quality`. For the old mapping, use `9 - (int) round($oldQuality / 100 * 9)`.
- `ImageCompressionOptions` adds `compressionLevel`, `avifSpeed` and `onlyIfSmaller`. Same-format results are enforced.
- Seekable stream positions are preserved; one-shot streams are consumed by the operation, never by capability probes. Custom codecs receive raw bytes from the orchestrator.
- Limits default to 32 MiB, 16 million pixels and 8192 pixels in either dimension, and 64 MiB encoded output. Configure explicit limits for larger trusted sources.
- JPEG EXIF orientation is applied during re-encoding. Full metadata and ICC profile preservation are not promised.

- Result objects reject empty bytes, non-image or parameterized MIME types, and invalid extensions. MIME and extension metadata are normalized to lowercase.

- Catch operation failures via `CompressionExceptionInterface`, filesystem access via `CompressionFileExceptionInterface`, and stream I/O via `CompressionStreamExceptionInterface`. Stream restoration failures implement `CompressionStreamPositionRestoreExceptionInterface`, retain both causes and no longer implement the compression exception interface. They are propagated by capability probes. Invalid configuration is a `CompressionConfigurationException` (also an `InvalidArgumentException`). Custom codecs must declare and implement the exception interfaces in their operation contracts.

- For image MIME types mapped in the default MIME catalog, result extensions must match that catalog. Unmapped custom image types can supply their own valid extension.

- AVIF input with non-identity display transformations of the primary color item is rejected instead of silently dropping those transformations during re-encoding. Identity, unused and independent thumbnail properties remain accepted.

- AVIF movie containers require the explicit still-image major brand `avif`; an ambiguous major brand can cause libavif to select a track and silently lose frames. The existing rejection of `avis` remains unchanged.

- WebP RIFF framing is checked through the entire declared container, including trailing metadata chunks and padding. Data outside the declared RIFF boundary remains permitted.

- GD uses seven-bit internal alpha precision. PNG's lossless encoding does not guarantee exact preservation of every original eight-bit alpha sample through GD.

- WebP still-image validation also rejects multiple image bitstreams, duplicate or misplaced extended headers, and animation frame chunks even when the animation flag is clear. Unflagged animation control metadata alone remains accepted.

- `ImageCompressor::compressFile()` reads a caller-authorized regular file within the configured input limit and returns a `CompressedImage` without overwriting the source.

- Container factories now accept `Componenta\Config\ContainerValue` instead of a raw PSR-11 container. Service IDs and class-name registrations are unchanged. For direct factory calls, supply a `ContainerValue` with the actual container and configuration; otherwise use normal service resolution or `createDefault()`. Invalid configured dependencies now raise `InvalidContainerValueException` instead of a PHP type error.

- Stream reading uses `componenta/stream-reader:^1.0` with the same ownership and size-limit policy. The compression and stream failure contracts remain separate. A stream returning more bytes than requested is a stream contract violation, not a valid oversized input.

- Use `Componenta\Image\Processing\ImageProcessingLimits` in place of the former package-specific limits class, including the DI service ID. Invalid limits throw `InvalidArgumentException`.

- Install `componenta/gd-image-processor:^1.0` explicitly when using built-in GD codecs. Custom codecs can be used without it. GD codecs accept an optional processor compatible with GD encoding options.

- `ProcessorCompressor` adapts an arbitrary `ImageProcessorInterface`; per-call `encodingOptions` accepts engine-owned settings without combining them with the existing convenience fields. GD codecs accept this option as well.
