<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Model\View\CompactEscaper;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\View\Element\BlockInterface;
use Magento\Framework\View\TemplateEngine\Php;

/**
 * Gives the templates of opted-in modules CompactEscaper as $escaper on pages rendered by Hyvä Admin.
 *
 * A module opts in with one item in the "modules" argument of this class (etc/adminhtml/di.xml):
 * <item name="Vendor_Module" xsi:type="string">Vendor_Module</item>. Only do that once every escapeHtmlAttr() output
 * of $escaper in the module's templates sits inside a quoted attribute or element text; see CompactEscaper.
 * Templates of other modules, and every template outside Hyvä Admin pages, keep Magento's escaper.
 */
class UseCompactEscaper
{
    /** @var string[]|null Directory prefixes of the opted-in modules, as registered and resolved. */
    private ?array $prefixes = null;

    /** @var bool[] Whether a template file belongs to an opted-in module, by file name. */
    private array $optedIn = [];

    /**
     * @param string[] $modules Module names whose templates get the compact escaper.
     */
    public function __construct(
        private readonly CompactEscaper $escaper,
        private readonly CurrentTheme $currentTheme,
        private readonly ComponentRegistrarInterface $components,
        private readonly array $modules = []
    ) {
    }

    /**
     * @param Php $subject
     * @param BlockInterface $block
     * @param string $fileName
     * @param array $dictionary
     * @return array|null
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeRender(Php $subject, BlockInterface $block, $fileName, array $dictionary = []): ?array
    {
        $fileName = (string) $fileName;
        if (isset($dictionary['escaper'])
            || !($this->optedIn[$fileName] ??= $this->belongsToOptedInModule($fileName))
            || !$this->currentTheme->isHyva()
        ) {
            return null;
        }
        $dictionary['escaper'] = $this->escaper;

        return [$block, $fileName, $dictionary];
    }

    private function belongsToOptedInModule(string $fileName): bool
    {
        if ($this->prefixes === null) {
            $this->prefixes = [];
            foreach (array_filter($this->modules) as $module) {
                $path = $this->components->getPath(ComponentRegistrar::MODULE, (string) $module);
                if ($path === null || $path === '') {
                    continue;
                }
                // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Match templates found through a symlinked module path.
                foreach (array_unique([$path, (string) realpath($path)]) as $directory) {
                    if ($directory !== '') {
                        $this->prefixes[] = rtrim($directory, '/') . '/';
                    }
                }
            }
        }
        foreach ($this->prefixes as $prefix) {
            if (str_starts_with($fileName, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
