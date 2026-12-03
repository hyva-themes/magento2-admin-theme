<?php

declare(strict_types=1);

$root = getcwd() . '/pub/static/_cache/hyva-admin';
$releases = glob($root . '/releases/*.json');
if (count($releases) !== 1) {
    throw new RuntimeException('Expected one release manifest from admin static deployment.');
}
$manifest = json_decode(file_get_contents($releases[0]), true, flags: JSON_THROW_ON_ERROR);
foreach (['native', 'compat'] as $surface) {
    $stylesheet = $root . '/' . $manifest['source'] . '/' . $surface . '-' . $manifest[$surface]['css'] . '.css';
    if (!is_file($stylesheet) || hash_file('sha256', $stylesheet) !== $manifest[$surface]['css']
        || filesize($stylesheet) !== $manifest[$surface]['bytes']
    ) {
        throw new RuntimeException("Expected a verified $surface stylesheet from the PHP build.");
    }
    printf("PASS  Magento admin static deployment published the %s stylesheet, %s bytes.\n", $surface, number_format(filesize($stylesheet)));
}
