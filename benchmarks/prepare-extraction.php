<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$shared = [
    'componenta/file-reader' => ['.comparison-file-reader', '1.0.0'],
    'componenta/resource-stream-reader' => ['.comparison-resource-stream-reader', '1.0.0'],
    'componenta/stream-reader' => ['.comparison-stream-reader', '1.0.0'],
    'componenta/mimetype-detector' => ['.comparison-detector', '3.0.0'],
];

// The current candidate is prepared by tests/integration/prepare-dependencies.sh.
// The reference keeps its original, independently pinned package manifests.
foreach ([
    $root . '/.regression-baseline' => [
        'componenta/image-processing' => ['.comparison-before-core', '1.0.0'],
    ],
] as $directory => $dependencies) {
    $path = $directory . '/composer.json';
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Unable to read comparison manifest.');
    }
    $manifest = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    $manifest['repositories'] = [];
    foreach ($dependencies + $shared as $package => [$location, $version]) {
        $manifest['repositories'][] = [
            'type' => 'path',
            'url' => $root . '/' . $location,
            'options' => ['symlink' => true, 'versions' => [$package => $version]],
        ];
    }
    $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
    if (file_put_contents($path, $json) !== strlen($json)) {
        throw new RuntimeException('Unable to prepare comparison manifest.');
    }
}
