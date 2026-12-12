<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Styles;

use Magento\Framework\App\Cache\Type\Layout as LayoutCache;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\File\CollectorInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Psr\Log\LoggerInterface;
use SimpleXMLElement;

/**
 * Reads the style overrides of an admin theme from its `hyva_admin_styles` layout handle.
 *
 * The handle is never part of a page: it is merged on its own for the Hyvä admin theme of the request, through
 * Magento's layout processor, so the theme fallback applies (modules in sequence order, then each theme from
 * Hyva/admin down to the child) and the result is the same for a full page, a compatibility-shell page, an AJAX
 * fragment or the console. The overrides are the `styles` argument of the `hyva.admin.styles` block:
 *
 *     <referenceBlock name="hyva.admin.styles">
 *         <arguments>
 *             <argument name="styles" xsi:type="array">
 *                 <item name="panel" xsi:type="string">rounded-none border-2 border-black p-6</item>
 *                 <item name="button.primary" xsi:type="array">
 *                     <item name="remove" xsi:type="string">bg-action</item>
 *                     <item name="add" xsi:type="string">bg-black</item>
 *                 </item>
 *                 <item name="dialog" xsi:type="null"/>
 *             </argument>
 *         </arguments>
 *     </referenceBlock>
 *
 * Every file's items are kept as operations in load order; Styles applies them in turn. The parsed result is cached
 * with the layout, so `cache:clean layout` picks up an edited file.
 */
class LayoutStyles
{
    public const HANDLE = 'hyva_admin_styles';
    public const BLOCK = 'hyva.admin.styles';
    public const ARGUMENT = 'styles';

    private const CACHE_KEY = 'hyva_admin_style_overrides_';
    private const XSI = 'http://www.w3.org/2001/XMLSchema-instance';

    public function __construct(
        private readonly ProcessorFactory $processors,
        private readonly LayoutCache $cache,
        private readonly LoggerInterface $logger,
        private readonly ?CollectorInterface $layoutFiles = null,
        private readonly ?CollectorInterface $pageLayoutFiles = null
    ) {
    }

    /**
     * @return list<array{name: string, set?: string, add?: list<string>, remove?: list<string>, reset?: true}>
     */
    public function operations(ThemeInterface $theme): array
    {
        $key = self::CACHE_KEY . $theme->getArea() . '_' . $theme->getId();
        $cached = $this->cache->load($key);
        $operations = is_string($cached) ? json_decode($cached, true) : null;
        if (!is_array($operations)) {
            // The processor caches every layout file of the theme under the key a page uses. Outside the admin
            // area (the console) Magento's own file sources would fill that cache without the Hyvä Admin layout
            // reset, and every admin page would then fail until the layout cache is cleaned.
            $arguments = ['theme' => $theme];
            if ($this->layoutFiles !== null && $this->pageLayoutFiles !== null) {
                $arguments += ['fileSource' => $this->layoutFiles, 'pageLayoutFileSource' => $this->pageLayoutFiles];
            }
            $xml = $this->processors->create($arguments)->load([self::HANDLE])->asSimplexml();
            $operations = $xml instanceof SimpleXMLElement ? $this->parse($xml) : [];
            $this->cache->save((string) json_encode($operations), $key, [LayoutCache::CACHE_TAG]);
        }

        return $operations;
    }

    /** @return list<array{name: string, set?: string, add?: list<string>, remove?: list<string>, reset?: true}> */
    public function parse(SimpleXMLElement $xml): array
    {
        $operations = [];
        $path = sprintf(
            '//*[(local-name()="block" or local-name()="referenceBlock") and @name="%s"]'
            . '/arguments/argument[@name="%s"]/item',
            self::BLOCK,
            self::ARGUMENT
        );
        foreach ($xml->xpath($path) ?: [] as $item) {
            $name = trim((string) $item['name']);
            $type = (string) ($item->attributes(self::XSI)['type'] ?? 'string');
            if ($name === '') {
                continue;
            }
            if ($type === 'null') {
                $operations[] = ['name' => $name, 'reset' => true];
            } elseif ($type === 'string') {
                $operations[] = ['name' => $name, 'set' => self::normalise((string) $item)];
            } elseif ($type === 'array') {
                $operation = ['name' => $name];
                foreach ($item->item as $child) {
                    $key = (string) $child['name'];
                    if ($key === 'value') {
                        $operation['set'] = self::normalise((string) $child);
                    } elseif ($key === 'add' || $key === 'remove') {
                        $operation[$key] = self::tokens((string) $child);
                    } else {
                        $this->logger->warning(sprintf(
                            'Hyvä Admin style %s: ignored "%s"; use value, add or remove.',
                            $name,
                            $key
                        ));
                    }
                }
                $operations[] = $operation;
            } else {
                $this->logger->warning(sprintf(
                    'Hyvä Admin style %s: ignored xsi:type="%s"; use string, array or null.',
                    $name,
                    $type
                ));
            }
        }

        return $operations;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction -- A pure helper shared with Styles.
    public static function normalise(string $classes): string
    {
        return implode(' ', self::tokens($classes));
    }

    /** @return list<string> */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A pure helper shared with Styles.
    public static function tokens(string $classes): array
    {
        return preg_split('/\s+/', trim($classes), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
