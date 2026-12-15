<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

/**
 * A file on a small white tile whose icon shows its type, read from the end of its name (design system upload tile;
 * Lucide file icons under the Icons folder `files`). A file that is a link shows the link icon; any other ending shows
 * the plain file. Print the tile with an icon from icon(), or hand types() to a script that names files itself:
 *
 *     <span class="<?= $escaper->escapeHtmlAttr(FileTile::TILE) ?>">
 *         <?= $icons->renderHtml(FileTile::icon($fileName), FileTile::ICON) ?>
 *     </span>
 */
class FileTile
{
    /** 32px: list rows. */
    public const TILE = 'grid size-8 flex-none place-items-center rounded-tile bg-surface text-secondary'
        . ' shadow-[inset_0_0_0_1px_var(--color-line),var(--shadow-control)]';

    /** 40px: a file on its own, as in an upload field. */
    public const TILE_LG = 'grid size-10 flex-none place-items-center rounded-control bg-surface text-secondary'
        . ' shadow-[inset_0_0_0_1px_var(--color-line),var(--shadow-control)]';

    public const ICON = 'size-4';

    public const ICON_LG = 'size-5';

    /** The icon of a file that is an address on another server. @not-a-style: an icon name, not classes. */
    public const LINK = 'files/link';

    /** The icon of a file of no known type. @not-a-style */
    public const FILE = 'files/file';

    /** Icon => the file name endings it stands for. */
    private const TYPES = [
        'files/file-archive' => ['zip', 'rar', '7z', 'gz', 'tgz', 'tar', 'bz2', 'xz'],
        'files/file-text' => ['pdf', 'doc', 'docx', 'txt', 'rtf', 'epub', 'md', 'odt', 'pages', 'mobi'],
        'files/file-image' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'tif', 'tiff', 'heic', 'avif', 'psd'],
        'files/file-video' => ['mp4', 'mov', 'webm', 'avi', 'mkv', 'm4v'],
        'files/file-audio' => ['mp3', 'wav', 'flac', 'm4a', 'aac', 'ogg', 'aiff'],
        'files/file-box' => ['stl', 'obj', '3mf', 'step', 'stp', 'fbx', 'glb', 'gltf', 'blend'],
        'files/file-spreadsheet' => ['csv', 'xls', 'xlsx', 'numbers', 'ods'],
        'files/file-code' => ['json', 'xml', 'html', 'css', 'js', 'py'],
        'files/file-type' => ['ttf', 'otf', 'woff', 'woff2'],
        'files/file-key' => ['key', 'lic', 'license'],
    ];

    /** The icon for a file name, or for a link. */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function icon(string $fileName, bool $link = false): string
    {
        if ($link) {
            return self::LINK;
        }
        $dot = strrpos($fileName, '.');
        $extension = $dot === false ? '' : strtolower(substr($fileName, $dot + 1));

        return self::types()[$extension] ?? self::FILE;
    }

    /**
     * Every known file name ending and its icon, for scripts.
     *
     * @return array<string, string>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function types(): array
    {
        $types = [];
        foreach (self::TYPES as $icon => $extensions) {
            foreach ($extensions as $extension) {
                $types[$extension] = $icon;
            }
        }

        return $types;
    }

    /**
     * Every icon a tile can show, for a script that clones them.
     *
     * @return list<string>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function icons(): array
    {
        return [...array_keys(self::TYPES), self::LINK, self::FILE];
    }
}
