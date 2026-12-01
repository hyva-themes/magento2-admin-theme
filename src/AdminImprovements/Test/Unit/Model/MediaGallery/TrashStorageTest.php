<?php

declare(strict_types=1);

namespace Hyva\AdminImprovements\Test\Unit\Model\MediaGallery;

use Hyva\AdminImprovements\Model\MediaGallery\TrashStorage;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadFactory;
use Magento\Framework\Filesystem\Directory\WriteFactory;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Filesystem\Io\File as LocalFiles;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\MediaGalleryApi\Api\IsPathExcludedInterface;
use Magento\MediaStorage\Helper\File\Storage\Database;
use PHPUnit\Framework\TestCase;

class TrashStorageTest extends TestCase
{
    private string $root;
    private TrashStorage $storage;
    private const FILE = 'wysiwyg/sample.jpg';
    private const KEY = '0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hyva-trash-test-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/pub/media/wysiwyg', 0700, true);
        mkdir($this->root . '/var', 0700);
        $drivers = new DriverPool();
        $this->storage = new TrashStorage(
            new Filesystem(new DirectoryList($this->root), new ReadFactory($drivers), new WriteFactory($drivers)),
            $this->createStub(IsPathExcludedInterface::class),
            $this->createStub(Database::class),
            $this->createStub(Manager::class),
            $this->createStub(ObjectManagerInterface::class),
            new LocalFiles()
        );
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($files, \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    public function testArchiveCleanupAndRestoreCanResume(): void
    {
        $original = $this->root . '/pub/media/' . self::FILE;
        file_put_contents($original, 'archived content');
        self::assertSame($this->storage->volumeId(), $this->storage->volumeId());
        $identity = $this->storage->archive(self::FILE, self::KEY);
        self::assertFileExists($original);
        $this->storage->removeOriginal(self::FILE, self::KEY, $identity);
        $this->storage->removeOriginal(self::FILE, self::KEY, $identity);
        self::assertFileDoesNotExist($original);
        $this->storage->restore(self::FILE, self::KEY);
        $this->storage->restore(self::FILE, self::KEY);
        self::assertTrue($this->storage->ownsRestore(self::FILE, self::KEY));
        self::assertSame('archived content', file_get_contents($original));
    }

    public function testIndependentUploadsSurviveAnInterruptedClaim(): void
    {
        $original = $this->root . '/pub/media/' . self::FILE;
        $claim = dirname($original) . '/.hyva-media-' . self::KEY . '.claim';
        file_put_contents($original, 'selected image');
        $identity = $this->storage->archive(self::FILE, self::KEY);
        file_put_contents($original . '.new', 'first replacement');
        rename($original . '.new', $claim);
        file_put_contents($original, 'second replacement');
        try {
            $this->storage->removeOriginal(self::FILE, self::KEY, $identity);
            self::fail('The occupied destination must keep both replacements for recovery.');
        } catch (LocalizedException) {
            self::assertSame('first replacement', file_get_contents($claim));
            self::assertSame('second replacement', file_get_contents($original));
        }
        unlink($original);
        $this->storage->removeOriginal(self::FILE, self::KEY, $identity);
        self::assertSame('first replacement', file_get_contents($original));
        self::assertFileDoesNotExist($claim);
    }

    public function testPublishedRestoreCannotModifyThePrivateArchive(): void
    {
        $original = $this->root . '/pub/media/' . self::FILE;
        file_put_contents($original, 'archived content');
        $identity = $this->storage->archive(self::FILE, self::KEY);
        $this->storage->removeOriginal(self::FILE, self::KEY, $identity);
        $this->storage->restore(self::FILE, self::KEY);
        file_put_contents($original, 'changed after publication');
        self::assertTrue($this->storage->hasConflictingFile(self::FILE, self::KEY));
        self::assertSame('archived content', file_get_contents($this->root . '/var/hyva-admin/media-trash/' . self::KEY));
        $this->storage->discardUnpublishedRestore(self::FILE, self::KEY, false);
        self::assertSame('changed after publication', file_get_contents($original));
    }

    public function testCleanupPreservesIndependentUploadAndItsThumbnail(): void
    {
        $original = $this->root . '/pub/media/' . self::FILE;
        file_put_contents($original, 'first');
        $identity = $this->storage->archive(self::FILE, self::KEY);
        file_put_contents($original . '.replacement', 'other');
        rename($original . '.replacement', $original);
        $thumb = $this->root . '/pub/media/.thumbs/' . self::FILE;
        mkdir(dirname($thumb), 0700, true);
        file_put_contents($thumb, 'new thumbnail');
        $this->storage->removeOriginal(self::FILE, self::KEY, $identity);
        $this->storage->removeDerivedFiles(self::FILE);
        self::assertSame('other', file_get_contents($original));
        self::assertFileExists($thumb);
        self::assertTrue($this->storage->hasConflictingFile(self::FILE, self::KEY));
        $this->expectException(LocalizedException::class);
        $this->storage->restore(self::FILE, self::KEY);
    }
}
