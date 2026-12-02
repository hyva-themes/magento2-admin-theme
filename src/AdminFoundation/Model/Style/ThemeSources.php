<?php
declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

use InvalidArgumentException;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\View\Design\Theme\ListInterface;

class ThemeSources
{
    public const BASE = 'Hyva/admin';

    public function __construct(
        private readonly ListInterface $themes,
        private readonly ComponentRegistrar $registrar,
        private readonly File $file
    ) {
    }

    /** @return array<string, Entry> */
    public function getEntries(string $theme): array
    {
        if ($theme === self::BASE) {
            return [];
        }
        if (!preg_match('~^[\w-]+/[\w-]+$~D', $theme)) {
            throw new InvalidArgumentException('Expected an admin theme code such as Vendor/theme.');
        }
        $selected = $this->themes->getThemeByFullPath('adminhtml/' . $theme);
        $foundBase = false;
        $entries = [];
        foreach ($selected?->getInheritedThemes() ?? [] as $parent) {
            $name = $parent->getFullPath();
            if ($name === 'adminhtml/' . self::BASE) {
                $foundBase = true;
                continue;
            }
            if (!$foundBase) {
                continue;
            }
            $root = $this->registrar->getPath(ComponentRegistrar::THEME, $name);
            if (!$root || !($root = realpath($root))) {
                throw new InvalidArgumentException('Missing registered admin theme ' . $name);
            }
            $scan = [];
            foreach (['templates', 'layout', 'page_layout', 'ui_component'] as $directory) {
                foreach ([$root . '/' . $directory, ...$this->file->search('*/' . $directory, $root)] as $path) {
                    if ($this->file->isDirectory($path)) {
                        $scan[] = substr($path, strlen($root) + 1);
                    }
                }
            }
            $entries[$name] = new Entry($name, $root, null, null, $scan, []);
        }
        if (!$foundBase) {
            throw new InvalidArgumentException('Expected a child of the Hyva/admin theme: ' . $theme);
        }
        return $entries;
    }
}
