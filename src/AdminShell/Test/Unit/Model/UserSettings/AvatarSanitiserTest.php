<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\UserSettings;

use Hyva\AdminShell\Model\UserSettings\Sanitiser\Avatar;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AvatarSanitiserTest extends TestCase
{
    private const VALID = [
        'file' => 'hyva_admin/avatar/0123456789abcdef0123456789abcdef.webp',
        'hash' => '0123456789ab',
        'uploadedAt' => 1765100000,
    ];

    public function testKeepsOnlyTheKnownKeys(): void
    {
        self::assertSame(self::VALID, (new Avatar())->sanitise(self::VALID + ['extra' => 'x'], 1));
    }

    #[DataProvider('invalid')]
    public function testRejectsAnythingAvatarStorageDidNotWrite(array $value): void
    {
        $this->expectException(LocalizedException::class);
        (new Avatar())->sanitise($value, 1);
    }

    public static function invalid(): array
    {
        return [
            'empty' => [[]],
            'path traversal' => [['file' => 'hyva_admin/avatar/../../app/etc/env.php'] + self::VALID],
            'other folder' => [['file' => 'catalog/0123456789abcdef0123456789abcdef.png'] + self::VALID],
            'svg' => [['file' => 'hyva_admin/avatar/0123456789abcdef0123456789abcdef.svg'] + self::VALID],
            'guessable name' => [['file' => 'hyva_admin/avatar/1.png'] + self::VALID],
            'bad hash' => [['hash' => '"><script>'] + self::VALID],
            'no time' => [['uploadedAt' => '2026-12-07'] + self::VALID],
        ];
    }
}
