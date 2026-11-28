<?php

declare(strict_types=1);

use Componenta\Image\Compressor\Benchmarks\RssRegression;

require __DIR__ . '/RssRegression.php';

try {
    $path = $argv[1] ?? throw new InvalidArgumentException('Usage: check-extraction.php LOG CASE...');
    $cases = array_map(static fn(string $case): string => str_replace(':', '->', $case), array_slice($argv, 2));
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        throw new RuntimeException('Unable to read comparison log.');
    }
    $rows = [];
    $hashes = [];
    $measurements = [];
    foreach ($lines as $line) {
        $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($row)) {
            throw new InvalidArgumentException('Invalid comparison row.');
        }
        $case = $row['case'] ?? null;
        $version = $row['version'] ?? null;
        $hash = $row['output_sha256'] ?? null;
        if (!is_string($case) || !in_array($case, $cases, true) || !in_array($version, ['reference', 'v2'], true)
            || !is_string($hash) || preg_match('/\A[0-9a-f]{64}\z/', $hash) !== 1) {
            throw new InvalidArgumentException('Invalid extraction comparison identity or output hash.');
        }
        $rows[] = $row;
        $hashes[$case][$hash] = true;
        $measurements[$case][$version]['time_ms'][] = $row['time_ms'] ?? null;
        $measurements[$case][$version]['peak_rss_kib'][] = $row['peak_rss_kib'] ?? null;
    }
    $regressions = RssRegression::detect($rows, $cases);
    foreach ($cases as $case) {
        if (count($hashes[$case] ?? []) !== 1) {
            throw new RuntimeException('Encoded bytes differ across package layouts: ' . $case);
        }
        $medians = [];
        foreach (['reference', 'v2'] as $version) {
            foreach (['time_ms', 'peak_rss_kib'] as $metric) {
                $values = $measurements[$case][$version][$metric];
                sort($values, SORT_NUMERIC);
                $medians[$version][$metric] = $values[1];
            }
        }
        echo json_encode(['case' => $case, 'before' => $medians['reference'], 'after' => $medians['v2'], 'identical_output' => true], JSON_THROW_ON_ERROR), PHP_EOL;
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(2);
}
if ($regressions !== []) {
    fwrite(STDERR, implode(PHP_EOL, $regressions) . PHP_EOL);
    exit(1);
}

echo 'Extraction preserves encoded bytes and has no material time or peak RSS regression.', PHP_EOL;
