<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Ui;

use Hyva\AdminCompatibility\Model\Form\Compatibility;
use Magento\Framework\App\Area;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\RequireJs\Config\File\Collector\Aggregated;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\FileSystem;

/**
 * Finds RequireJS mixins and module replacements that change the JavaScript a native form stands in for.
 * Magento declares them in requirejs-config.js, so no extension author has to tell Hyvä about them.
 */
class JsOverrides
{
    public const VALIDATOR = 'Magento_Ui/js/lib/validation/validator';
    private const CACHE = 'hyva_admin_js_overrides_';
    private const MODULE_FILE = '~\A[A-Z]\w*_\w+/~';
    private const ELEMENT = 'Magento_Ui/js/form/element/';
    private const FORM_RUNTIME = [
        'Magento_Ui/js/form/form', 'Magento_Ui/js/form/provider', 'Magento_Ui/js/form/client', 'Magento_Ui/js/form/adapter',
        'Magento_Ui/js/form/components/fieldset', 'Magento_Ui/js/lib/collapsible', self::ELEMENT . 'abstract',
        'Magento_Ui/js/lib/core/element/element', 'uiElement', 'Magento_Ui/js/lib/core/collection', 'uiCollection',
        'uiComponent', 'Magento_Ui/js/lib/core/class', 'uiClass', self::VALIDATOR,
        'Magento_Ui/js/lib/validation/rules', 'Magento_Ui/js/lib/validation/utils',
    ];
    private const ALIASES = [
        'uiElement' => 'Magento_Ui/js/lib/core/element/element', 'uiCollection' => 'Magento_Ui/js/lib/core/collection',
        'uiComponent' => 'Magento_Ui/js/lib/core/collection', 'uiClass' => 'Magento_Ui/js/lib/core/class',
    ];
    private const PARENTS = [
        self::ELEMENT . 'multiselect' => [self::ELEMENT . 'select'],
        self::ELEMENT . 'ui-select' => [self::ELEMENT . 'select'],
        self::ELEMENT . 'country' => [self::ELEMENT . 'select'],
        self::ELEMENT . 'region' => [self::ELEMENT . 'select'],
        self::ELEMENT . 'post-code' => [self::ELEMENT . 'abstract'],
        self::ELEMENT . 'color-picker' => [self::ELEMENT . 'abstract'],
        self::ELEMENT . 'image-uploader' => [self::ELEMENT . 'file-uploader'],
        self::ELEMENT . 'wysiwyg' => [self::ELEMENT . 'abstract'],
        'Magento_Ui/js/form/components/insert-listing' => ['Magento_Ui/js/form/components/insert'],
        'Magento_Ui/js/form/components/insert-form' => ['Magento_Ui/js/form/components/insert'],
        'Magento_Ui/js/dynamic-rows/dynamic-rows-grid' => ['Magento_Ui/js/dynamic-rows/dynamic-rows'],
    ];

    private array $indexes = [];

    public function __construct(
        private readonly Aggregated $files,
        private readonly RequireJsSource $reader,
        private readonly Compatibility $compatibility,
        private readonly CacheInterface $cache,
        private readonly SerializerInterface $serializer,
        private readonly DesignInterface $design,
        private readonly FileSystem $viewFiles,
        private readonly File $driver
    ) {
    }

    /**
     * @return array<int, array{code: string, target?: string, source: string}> reasons to keep the form on Magento
     */
    public function conflicts(UiComponentInterface $form, ?ThemeInterface $theme = null): array
    {
        $modules = array_fill_keys(self::FORM_RUNTIME, true);
        $this->collect($form, $modules);
        return $this->moduleConflicts(array_keys($modules), $theme);
    }

    /**
     * The same check for modules a native widget stands in for without a UI component tree, such as a wizard
     * Magento loads on demand.
     *
     * @param string[] $modules AMD module ids
     * @return array<int, array{code: string, target?: string, source: string}>
     */
    public function moduleConflicts(array $modules, ?ThemeInterface $theme = null): array
    {
        $modules = array_fill_keys($modules, true);
        $index = $this->index($theme ?? $this->design->getDesignTheme());
        $conflicts = [];
        foreach ($index['unreadable'] as $source) {
            $conflicts[] = ['code' => 'form-javascript-config-unreadable', 'source' => $source];
        }
        for ($queue = array_keys($modules); $queue;) {
            $module = array_shift($queue);
            $related = self::PARENTS[$module] ?? [];
            $mapped = $index['map'][$module] ?? null;
            if ($mapped !== null && $mapped === (self::ALIASES[$module] ?? $mapped) && !preg_match(self::MODULE_FILE, $module)) {
                // "uiElement" style names are aliases. The module they point to is the one that can be changed.
                $related[] = $mapped;
            } elseif ($mapped !== null && !$this->compatibility->allowsMixin($mapped)) {
                $conflicts[] = ['code' => 'form-javascript-replaced', 'target' => $module, 'source' => $mapped];
            }
            foreach ($index['mixins'][$module] ?? [] as $mixin => $addsOnlyNewRules) {
                if (!$addsOnlyNewRules && !$this->compatibility->allowsMixin($mixin)) {
                    $conflicts[] = ['code' => 'form-javascript-mixin', 'target' => $module, 'source' => $mixin];
                }
            }
            foreach ($related as $next) {
                if (!isset($modules[$next])) {
                    $modules[$next] = true;
                    $queue[] = $next;
                }
            }
        }
        return $conflicts;
    }

    private function collect(UiComponentInterface $component, array &$modules): void
    {
        foreach (['config/component', 'js_config/component'] as $path) {
            $module = $component->getData($path);
            if (is_string($module) && $module !== '') {
                $modules[$module] = true;
            }
        }
        foreach ($component->getChildComponents() as $child) {
            $this->collect($child, $modules);
        }
    }

    private function index(ThemeInterface $theme): array
    {
        $id = self::CACHE . hash('sha256', (string) ($theme->getFullPath() ?: $theme->getId()));
        if (isset($this->indexes[$id])) {
            return $this->indexes[$id];
        }
        $cached = $this->cache->load($id);
        if (is_string($cached) && $cached !== '') {
            return $this->indexes[$id] = $this->serializer->unserialize($cached);
        }

        $index = ['mixins' => [], 'map' => [], 'unreadable' => []];
        $stockRules = null;
        foreach ($this->files->getFiles($theme, 'requirejs-config.js') as $file) {
            $config = $this->reader->config($this->driver->fileGetContents($file->getFilename()));
            if ($config === null) {
                $index['unreadable'][] = $file->getModule() ?: 'theme';
                continue;
            }
            foreach ($config['mixins'] as $target => $mixins) {
                foreach ($mixins as $mixin) {
                    $safe = false;
                    if ($target === self::VALIDATOR) {
                        $stockRules ??= $this->reader->ruleNames($this->source('Magento_Ui/js/lib/validation/rules', $theme) ?? '');
                        $source = $this->source($mixin, $theme);
                        $safe = $stockRules && $source !== null && $this->reader->addsOnlyNewRules($source, $stockRules);
                    }
                    $index['mixins'][$target][$mixin] = $safe;
                }
            }
            // A map key that is not a module Hyvä renders natively is only an alias and never matches a lookup.
            $index['map'] = $config['map'] + $index['map'];
        }
        $this->cache->save($this->serializer->serialize($index), $id, [ConfigCache::CACHE_TAG]);
        return $this->indexes[$id] = $index;
    }

    private function source(string $module, ThemeInterface $theme): ?string
    {
        if (!preg_match('~\A([A-Z]\w*_\w+)/([\w./-]+)\z~', $module, $match) || str_contains($match[2], '..')) {
            return null;
        }
        try {
            $file = $this->viewFiles->getStaticFileName($match[1] . '::' . $match[2] . '.js', [
                'area' => Area::AREA_ADMINHTML,
                'themeModel' => $theme,
            ]);
            return $file ? $this->driver->fileGetContents($file) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
