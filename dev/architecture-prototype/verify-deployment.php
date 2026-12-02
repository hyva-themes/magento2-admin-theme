<?php

declare(strict_types=1);

$root = getcwd() . '/pub/static/_cache/hyva-admin';
$releases = glob($root . '/releases/*.json');
if (count($releases) !== 1) {
    throw new RuntimeException('Expected one release manifest from admin static deployment.');
}
$manifest = json_decode(file_get_contents($releases[0]), true, flags: JSON_THROW_ON_ERROR);
$stylesheet = $root . '/' . $manifest['source'] . '/styles-' . $manifest['css'] . '.css';
if ($manifest['engine'] !== 'php' || !is_file($stylesheet) || hash_file('sha256', $stylesheet) !== $manifest['css']) {
    throw new RuntimeException('Expected a verified stylesheet from the default PHP build.');
}
printf("PASS  Magento admin static deployment published %s bytes via PHP.\n", number_format(filesize($stylesheet)));
