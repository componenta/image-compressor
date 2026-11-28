<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\ImageCompressionOptions;

function independentAlphaPngChunk(string $type, string $data): string
{
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

function independentAlphaPngFixture(): string
{
    $samples = '';
    for ($alpha = 0; $alpha <= 255; ++$alpha) {
        $samples .= pack('C4', 40, 80, 140, $alpha);
    }

    return "\x89PNG\r\n\x1a\n"
        . independentAlphaPngChunk('IHDR', pack('N2C5', 256, 1, 8, 6, 0, 0, 0))
        . independentAlphaPngChunk('IDAT', gzcompress("\0" . $samples))
        . independentAlphaPngChunk('IEND', '');
}

/** Read the single RGBA scanline independently of GD, including PNG filtering. */
function independentAlphaPngScanline(string $png): string
{
    expect(substr($png, 12, 4))->toBe('IHDR');
    expect(unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', $png, 16))
        ->toBe(['width' => 256, 'height' => 1, 'depth' => 8, 'color' => 6, 'compression' => 0, 'filter' => 0, 'interlace' => 0]);
    $compressed = '';
    for ($offset = 8, $end = strlen($png); $offset <= $end - 12;) {
        $length = unpack('N', $png, $offset)[1];
        expect($length)->toBeLessThanOrEqual($end - $offset - 12);
        if (substr($png, $offset + 4, 4) === 'IDAT') {
            $compressed .= substr($png, $offset + 8, $length);
        }
        $offset += $length + 12;
    }

    $scanline = gzuncompress($compressed, 1025);
    expect($scanline)->toBeString()->toHaveLength(1025);
    $filter = ord($scanline[0]);
    $decoded = '';
    for ($index = 0; $index < 1024; ++$index) {
        $left = $index >= 4 ? ord($decoded[$index - 4]) : 0;
        // Above and upper-left are zero on the first scanline.
        $predictor = match ($filter) {
            0, 2 => 0,
            1, 4 => $left,
            3 => intdiv($left, 2),
            default => throw new RuntimeException('Unknown PNG filter.'),
        };
        $decoded .= chr((ord($scanline[$index + 1]) + $predictor) & 0xff);
    }

    return $decoded;
}

test('PNG recompression preserves RGB and bounds alpha rounding on independent eight-bit samples', function (int $level): void {
    $source = independentAlphaPngFixture();
    $result = (new GdPngCompressor())->compress($source, new ImageCompressionOptions(compressionLevel: $level));
    $decoded = independentAlphaPngScanline($result->content);
    for ($alpha = 0; $alpha <= 255; ++$alpha) {
        $offset = $alpha * 4;
        expect(substr($decoded, $offset, 3))->toBe(pack('C3', 40, 80, 140));
        // GD stores alpha at seven bits: the underlying encoder may round
        // intermediate eight-bit values by one, regardless of PNG level.
        expect(abs(ord($decoded[$offset + 3]) - $alpha))->toBeLessThanOrEqual(1);
    }
    expect(ord($decoded[3]))->toBe(0);
    expect(ord($decoded[1023]))->toBe(255);
})->with([0, 6, 9]);
