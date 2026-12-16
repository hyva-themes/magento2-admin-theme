<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Backend\Model\Auth\Session;
use Magento\Catalog\Model\Product;
use Magento\Downloadable\Model\Link;
use Magento\Downloadable\Model\Sample;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\ObjectManagerInterface;

class DownloadableFileStage
{
    public const FIELD = 'hyva_admin_downloadable_files';
    private const MAX_STAGES = 12;
    private const MAX_FILES = 48;

    public function __construct(
        private readonly Session $session,
        private readonly Filesystem $filesystem,
        private readonly EncryptorInterface $encryptor,
        private readonly FormKey $formKey,
        private readonly ObjectManagerInterface $objects
    ) {
    }

    public function prepare(Product $product): ?array
    {
        if ((int) $product->getStoreId() || $product->getTypeId() !== ScopedDownloadable::TYPE
            || $product->isReadonly() || !$this->userId()
        ) {
            return null;
        }
        $scope = [(int) $product->getId(), (int) $product->getAttributeSetId(), bin2hex(random_bytes(16))];
        return ['field' => self::FIELD, 'reference' => $this->encryptor->encrypt($this->signaturePrefix() . implode(':', $scope))];
    }

    public function supports(mixed $reference, int $product, int $attributeSet): bool
    {
        return $attributeSet > 0 && $this->context($reference) === [$product, $attributeSet];
    }

    public function record(mixed $reference, string $kind, string $temporary, array $upload): bool
    {
        $paths = $this->paths($kind);
        if (!$paths || $paths[0] !== $temporary || $this->context($reference) === null
            || !is_string($upload['file'] ?? null) || !is_string($upload['name'] ?? null) || !is_numeric($upload['size'] ?? null)
        ) {
            return false;
        }

        $stages = $this->stages();
        $files = $stages[$reference] ?? [];
        $key = $kind . ':' . $upload['file'];
        if ($files === false || (count($files) >= self::MAX_FILES && !isset($files[$key]))) {
            return false;
        }
        $hash = $this->digest($temporary, $upload['file'], (int) $upload['size']);
        if ($hash === null) {
            return false;
        }
        $file = ['file' => $upload['file'], 'name' => $upload['name'], 'size' => (string) $upload['size'], 'status' => 'new'];
        if (isset($files[$key])) {
            return $this->exact($file, $files[$key]['temporary']) && hash_equals($files[$key]['hash'], $hash);
        }
        $files[$key] = [
            'temporary' => $file,
            'hash' => $hash,
        ];
        unset($stages[$reference]);
        $stages[$reference] = $files;
        $this->session->setData(self::FIELD, array_slice($stages, -self::MAX_STAGES, null, true));
        return true;
    }

    public function moved(string $reference, string $temporary, string $final, mixed $source, string $destination): void
    {
        if (!is_array($source) || ($source[0]['status'] ?? null) !== 'new' || !is_string($source[0]['file'] ?? null)) {
            return;
        }
        $stages = $this->stages();
        foreach (['links', 'link_samples', 'samples'] as $kind) {
            if ($this->paths($kind) !== [$temporary, $final]) {
                continue;
            }
            $key = $kind . ':' . $source[0]['file'];
            $entry = $stages[$reference][$key] ?? null;
            if ($entry !== null && $this->exact($source[0], $entry['temporary'])
                && hash_equals($entry['hash'], $this->digest($final, $destination, (int) $entry['temporary']['size']) ?? '')
            ) {
                $entry['final'] = ['file' => $destination, 'status' => 'old'] + $entry['temporary'];
                $stages[$reference][$key] = $entry;
                $this->session->setData(self::FIELD, $stages);
            }
            return;
        }
    }

    public function prepareSave(string $reference, int $productId, mixed $downloads): ?array
    {
        $staged = $this->stages()[$reference] ?? [];
        if (!$staged || !is_array($downloads)) {
            return null;
        }
        $files = [];
        foreach (['link', 'sample'] as $group) {
            foreach ((array) ($downloads[$group] ?? []) as $row) {
                if (!is_array($row) || ($row['is_delete'] ?? null) === '1') {
                    continue;
                }
                $id = $row[$group . '_id'] ?? '';
                if (($row['type'] ?? null) === 'file') {
                    $files[] = [$group . 's', $id, $row['file'] ?? null];
                }
                if ($group === 'link' && ($row['sample']['type'] ?? null) === 'file') {
                    $files[] = ['link_samples', $id, $row['sample']['file'] ?? null];
                }
            }
        }
        $saved = null;
        $seen = $retained = [];
        foreach ($files as [$kind, $id, $value]) {
            if (!is_array($value) || !array_is_list($value) || count($value) !== 1
                || !is_string($value[0]['file'] ?? null) || !in_array($value[0]['status'] ?? null, ['new', 'old'], true)
            ) {
                return null;
            }
            $file = $value[0]['file'];
            $current = $this->resolve($reference, $kind, $value);
            if ($current && $current['value'] && $this->exact($value[0], $current['value'][0])) {
                $key = $current['key'];
                if (isset($seen[$key])) {
                    return null;
                }
                if ($value[0]['status'] === 'old') {
                    [$temporary, $final] = $this->paths($kind);
                    $retained[$temporary][$file] = ['final' => $final, 'kind' => $kind];
                }
                $seen[$key] = true;
                continue;
            }
            $saved ??= $this->savedFiles($productId);
            if ($value[0]['status'] !== 'old' || !(is_int($id) || is_string($id)) || ($saved[$kind][$id] ?? null) !== $file) {
                return null;
            }
        }
        return $retained;
    }

    public function restore(string $reference, string $kind, array $value): ?array
    {
        return $this->resolve($reference, $kind, $value)['value'] ?? null;
    }

    public function resolve(string $reference, string $kind, array $value): ?array
    {
        if (!array_is_list($value) || count($value) !== 1 || !is_array($value[0]) || !is_string($value[0]['file'] ?? null)) {
            return null;
        }
        $files = $this->stages()[$reference] ?? [];
        $paths = $this->paths($kind);
        if (!$files || !$paths) {
            return null;
        }
        [$temporary, $final] = $paths;
        $key = $kind . ':' . $value[0]['file'];
        $entry = $files[$key] ?? null;
        if ($entry && $this->exact($value[0], $entry['temporary'])) {
            $restored = hash_equals($entry['hash'], $this->digest($temporary, $value[0]['file'], (int) $value[0]['size']) ?? '')
                ? $value : $this->restoredFile($final, $entry);
            return ['key' => $key, 'value' => $restored, 'name' => $entry['temporary']['name']];
        }
        foreach ($files as $key => $entry) {
            if (str_starts_with($key, $kind . ':') && isset($entry['final']) && $this->exact($value[0], $entry['final'])) {
                return ['key' => $key, 'value' => $this->restoredFile($final, $entry), 'name' => $entry['temporary']['name']];
            }
        }
        return null;
    }

    public function release(string $reference): void
    {
        $stages = $this->stages();
        unset($stages[$reference]);
        $stages[$reference] = false;
        $this->session->setData(self::FIELD, array_slice($stages, -self::MAX_STAGES, null, true));
    }

    private function savedFiles(int $productId): array
    {
        if (!$productId) {
            return [];
        }
        $files = [];
        foreach ($this->objects->get(Link::class)->getCollection()->addProductToFilter($productId) as $link) {
            if ($link->getLinkType() === 'file') {
                $files['links'][$link->getId()] = $link->getLinkFile();
            }
            if ($link->getSampleType() === 'file') {
                $files['link_samples'][$link->getId()] = $link->getSampleFile();
            }
        }
        foreach ($this->objects->get(Sample::class)->getCollection()->addProductToFilter($productId) as $sample) {
            if ($sample->getSampleType() === 'file') {
                $files['samples'][$sample->getId()] = $sample->getSampleFile();
            }
        }
        return $files;
    }

    private function restoredFile(string $final, array $entry): ?array
    {
        $file = $entry['final'] ?? null;
        return $file && hash_equals($entry['hash'], $this->digest($final, $file['file'], (int) $file['size']) ?? '')
            ? [$file] : null;
    }

    private function exact(array $actual, array $expected): bool
    {
        ksort($actual);
        ksort($expected);
        return $actual === $expected;
    }

    private function paths(string $kind): ?array
    {
        if (!in_array($kind, ['links', 'link_samples', 'samples'], true)) {
            return null;
        }
        $type = $kind === 'samples' ? Sample::class : Link::class;
        if (!class_exists($type)) {
            return null;
        }
        $model = $this->objects->get($type);
        return $kind === 'link_samples'
            ? [$model->getBaseSampleTmpPath(), $model->getBaseSamplePath()]
            : [$model->getBaseTmpPath(), $model->getBasePath()];
    }

    private function digest(string $base, string $file, int $size): ?string
    {
        if (!preg_match('~\A/[a-z0-9_-]/[a-z0-9_-]/[a-z0-9_-][a-z0-9_.-]*\z~i', $file)) {
            return null;
        }
        try {
            $directory = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
            $path = $base . $file;
            if (!$directory->isFile($path) || (int) $directory->stat($path)['size'] !== $size) {
                return null;
            }
            $input = $directory->openFile($path);
            $digest = hash_init('sha256');
            try {
                while (!$input->eof()) {
                    hash_update($digest, $input->read(65536));
                }
                return hash_final($digest);
            } finally {
                $input->close();
            }
        } catch (FileSystemException) {
            return null;
        }
    }

    private function context(mixed $reference): ?array
    {
        if (!$this->userId() || !is_string($reference)
            || !preg_match('/\A[0-9]+:' . Encryptor::CIPHER_AEAD_CHACHA20POLY1305 . ':[A-Za-z0-9+\/=]{1,512}\z/', $reference)
        ) {
            return null;
        }
        try {
            $decoded = $this->encryptor->decrypt($reference);
        } catch (\Exception) {
            return null;
        }
        $prefix = $this->signaturePrefix();
        if (!str_starts_with($decoded, $prefix)
            || !preg_match('/\A([0-9]+):([1-9][0-9]*):[a-f0-9]{32}\z/', substr($decoded, strlen($prefix)), $parts)
        ) {
            return null;
        }
        return [(int) $parts[1], (int) $parts[2]];
    }

    private function signaturePrefix(): string
    {
        return implode(':', [self::FIELD, $this->userId(), $this->formKey->getFormKey(), '']);
    }

    private function userId(): int
    {
        return (int) $this->session->getUser()?->getId();
    }

    private function stages(): array
    {
        return (array) $this->session->getData(self::FIELD);
    }
}
