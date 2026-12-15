<?php

declare(strict_types=1);

$static = getcwd() . '/pub/static';
$root = $static . '/_cache/admin';
$releases = glob($root . '/releases/*.json');
if (count($releases) !== 1) {
    throw new RuntimeException('Expected one release manifest from admin static deployment.');
}
$manifest = json_decode(file_get_contents($releases[0]), true, flags: JSON_THROW_ON_ERROR);
foreach (['native', 'compat'] as $surface) {
    $stylesheet = $root . '/' . substr($manifest['source'], 0, 16) . '/' . $surface . '-' . substr($manifest[$surface]['css'], 0, 16) . '.css';
    if (!is_file($stylesheet) || hash_file('sha256', $stylesheet) !== $manifest[$surface]['css']
        || filesize($stylesheet) !== $manifest[$surface]['bytes']
    ) {
        throw new RuntimeException("Expected a verified $surface stylesheet from the PHP build.");
    }
    printf("PASS  Magento admin static deployment published the %s stylesheet, %s bytes.\n", $surface, number_format(filesize($stylesheet)));
}
foreach (['styles.css', 'scripts.js', 'inter-latin.woff2', 'inter-latin-ext.woff2'] as $file) {
    $contents = is_file($static . '/' . $file) ? (string) file_get_contents($static . '/' . $file) : '';
    if ($contents === '' || stripos($contents, 'hyv') !== false) {
        throw new RuntimeException("Expected an unbranded $file at the root of pub/static.");
    }
}
// phpcs:ignore Magento2.Security.LanguageConstruct.DirectOutput -- a CLI script prints its report.
echo "PASS  Magento admin static deployment published the sign-in page assets to the root of pub/static.\n";
