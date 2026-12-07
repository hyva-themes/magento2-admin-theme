<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\MediaGallery;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\MediaGalleryApi\Api\IsPathExcludedInterface;
use Magento\MediaGalleryUi\Model\Directories\GetDirectoryTree;
use Psr\Log\LoggerInterface;

/**
 * Moves gallery images and folders on plain Magento media storage. The asset rows keep their ids (keywords and
 * "used in" links survive) and only their path changes; derived thumbnails and renditions move along or are
 * dropped so they regenerate. Every path must sit inside a gallery root folder, must not be excluded by the
 * gallery configuration, and must resolve to itself, so symbolic links cannot lead out of the media directory.
 */
class MediaMove
{
    public const MAX_ASSETS = 100;
    private const LOCK = 'HYVA_ADMIN_MEDIA_MOVE';
    private const DERIVED = [Storage::THUMBS_DIRECTORY_NAME, '.renditions'];

    private ?WriteInterface $media = null;

    public function __construct(
        private readonly ResourceConnection $resources,
        private readonly Filesystem $filesystem,
        private readonly GetDirectoryTree $tree,
        private readonly IsPathExcludedInterface $excluded,
        private readonly LockManagerInterface $locks,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param int[] $ids
     * @return array{moved: array<int, array{id: int, from: string, to: string}>, skipped: string[]}
     */
    public function moveAssets(array $ids, string $target): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if (!$ids || count($ids) > self::MAX_ASSETS) {
            throw new LocalizedException(__('Select between 1 and %1 images to move.', self::MAX_ASSETS));
        }

        return $this->locked(function () use ($ids, $target): array {
            $roots = $this->roots();
            $this->assertFolder($target, $roots);
            $connection = $this->resources->getConnection();
            $table = $this->resources->getTableName('media_gallery_asset');
            $assets = $connection->fetchPairs(
                $connection->select()->from($table, ['id', 'path'])->where('id IN (?)', $ids)
            );
            if (count($assets) !== count($ids)) {
                throw new LocalizedException(__('Some selected images are no longer available. Refresh the gallery and try again.'));
            }

            $media = $this->media();
            $moved = [];
            $skipped = [];
            foreach ($ids as $id) {
                $old = (string) $assets[$id];
                $from = $this->parent($old);
                $name = (new \SplFileInfo(rtrim($old, '/')))->getFilename();
                $new = $target . '/' . $name;
                if ($old === $new) {
                    continue;
                }
                if (!$this->validPath($old, $roots) || $this->excluded->execute($old) || !$this->ownsPath($old, false)) {
                    $skipped[] = $name;
                    continue;
                }
                if ($media->isExist($new) || $connection->fetchOne(
                    $connection->select()->from($table, ['id'])->where('path = ?', $new)->limit(1)
                )) {
                    $skipped[] = $name;
                    continue;
                }

                $connection->beginTransaction();
                try {
                    $connection->update($table, ['path' => $new], ['id = ?' => $id, 'path = ?' => $old]);
                    if (!$media->getDriver()->rename($media->getAbsolutePath($old), $media->getAbsolutePath($new))) {
                        throw new LocalizedException(__('The image could not be moved.'));
                    }
                    $connection->commit();
                } catch (\Exception $exception) {
                    $connection->rollBack();
                    $this->logger->error('Could not move a media gallery image.', ['exception' => $exception]);
                    $skipped[] = $name;
                    continue;
                }
                $this->moveDerived($old, $new);
                $moved[] = ['id' => $id, 'from' => $from, 'to' => $target];
            }

            return ['moved' => $moved, 'skipped' => $skipped];
        });
    }

    /**
     * Moves $source into $parent, or renames it in place when $name is given. Returns the new path.
     */
    public function moveFolder(string $source, string $parent, ?string $name): string
    {
        return $this->locked(function () use ($source, $parent, $name): string {
            $rename = $name !== null;
            $parent = $rename ? $this->parent($source) : $parent;
            $name = $rename ? $name : (new \SplFileInfo(rtrim($source, '/')))->getFilename();
            $roots = $this->roots();
            if (in_array($source, $roots, true) || !$this->validPath($source, $roots)
                || ($rename && !preg_match('~\A[a-zA-Z0-9_\-]{1,128}\z~', $name))
            ) {
                throw new LocalizedException(__('Choose a valid media folder and destination.'));
            }
            $this->assertFolder($source, $roots);
            $this->assertFolder($parent, $roots);
            $target = $parent . '/' . $name;
            if ($source === $target || str_starts_with($target . '/', $source . '/')) {
                throw new LocalizedException(__('A folder cannot be moved into itself or one of its sub-folders.'));
            }
            $media = $this->media();
            if ($media->isExist($target) || $this->excluded->execute($target)) {
                throw new LocalizedException(__('A folder named "%1" already exists there, or the destination is protected.', $name));
            }

            $connection = $this->resources->getConnection();
            $table = $this->resources->getTableName('media_gallery_asset');
            $prefix = $source . '/';
            $newPath = new \Zend_Db_Expr(sprintf(
                'CONCAT(%s, SUBSTRING(CAST(path AS BINARY), %d))',
                $connection->quote($target . '/'),
                strlen($prefix) + 1
            ));
            $driver = $media->getDriver();
            $renamed = false;
            $connection->beginTransaction();
            try {
                $connection->update($table, ['path' => $newPath], [
                    sprintf('LEFT(CAST(path AS BINARY), %d) = ?', strlen($prefix)) => $prefix,
                ]);
                $renamed = $driver->rename($media->getAbsolutePath($source), $media->getAbsolutePath($target));
                if (!$renamed) {
                    throw new LocalizedException(__('The folder could not be moved.'));
                }
                $connection->commit();
            } catch (\Exception $exception) {
                $connection->rollBack();
                if ($renamed && !$media->isExist($source)) {
                    $driver->rename($media->getAbsolutePath($target), $media->getAbsolutePath($source));
                }
                throw $exception;
            }
            $this->moveDerived($source, $target);

            return $target;
        });
    }

    /**
     * @return string[] The gallery's root folders, the only places images and folders may live.
     */
    public function roots(): array
    {
        return array_column($this->tree->execute(null, false), 'path');
    }

    private function locked(callable $operation): mixed
    {
        if (!$this->locks->lock(self::LOCK, 0)) {
            throw new LocalizedException(__('Another media move is in progress. Try again shortly.'));
        }
        try {
            return $operation();
        } finally {
            $this->locks->unlock(self::LOCK);
        }
    }

    private function assertFolder(string $path, array $roots): void
    {
        if (!$this->validPath($path, $roots) || $this->excluded->execute($path) || !$this->media()->isDirectory($path)
            || !$this->ownsPath($path, true)
        ) {
            throw new LocalizedException(__('The folder "%1" is unavailable or protected.', $path));
        }
    }

    private function validPath(string $path, array $roots): bool
    {
        if ($path === '' || strlen($path) > 1024 || trim($path, '/') !== $path || str_contains($path, '\\')
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)|(?:^|/)\.|//|[\x00-\x1f\x7f]~', $path)
        ) {
            return false;
        }
        foreach ($roots as $root) {
            if ($path === $root || str_starts_with($path, $root . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The path must resolve to exactly where it claims to be inside the media directory: no symbolic link along
     * the way may point somewhere else.
     */
    private function ownsPath(string $path, bool $directory): bool
    {
        $media = $this->media();
        $driver = $media->getDriver();
        $base = $driver->getRealPath($media->getAbsolutePath());
        $real = $driver->getRealPath($media->getAbsolutePath($path));
        if ($base === false || $real === false) {
            return false;
        }

        return $real === rtrim($base, '/') . '/' . $path
            && ($directory ? $driver->isDirectory($real) : $driver->isFile($real));
    }

    private function moveDerived(string $old, string $new): void
    {
        $media = $this->media();
        foreach (self::DERIVED as $directory) {
            $from = $directory . '/' . $old;
            $to = $directory . '/' . $new;
            try {
                if (!$media->isExist($from)) {
                    continue;
                }
                if ($media->isExist($to)) {
                    $media->delete($from);
                    continue;
                }
                $media->create($this->parent($to));
                $media->getDriver()->rename($media->getAbsolutePath($from), $media->getAbsolutePath($to));
            } catch (\Exception $exception) {
                // Derived files regenerate on demand; a stale copy is only removed.
                $this->logger->debug('Could not move a derived media file.', ['exception' => $exception]);
                try {
                    $media->delete($from);
                } catch (\Exception) {
                    continue;
                }
            }
        }
    }

    private function parent(string $path): string
    {
        $separator = strrpos($path, '/');

        return $separator === false ? '' : substr($path, 0, $separator);
    }

    private function media(): WriteInterface
    {
        return $this->media ??= $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
    }
}
