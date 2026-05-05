<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Service;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Layout\Element as LayoutElement;

/**
 * Owns the rule "every layout handle that drives a Hyvä admin page also loads a
 * `hyva_`-prefixed twin." That rule applies in two phases of layout loading:
 *
 *   1. Runtime: when Magento composes the active handle list for the request,
 *      we add a `hyva_<handle>` for each existing handle. (Adapter:
 *      `Observer\AddLayoutHandles` on `layout_load_before`.)
 *   2. XML:    when the merged layout XML is loaded, we clone every
 *      `<update handle="X"/>` into a sibling `<update handle="hyva_X"/>` so
 *      handle-forwarding picks up the Hyvä prefix too. (Adapter:
 *      `Observer\AddLayoutHandleUpdates` on `load_file_layout_updates_xml_after`.)
 *
 * Two adapters at two Magento extension points; one rule. This service is the
 * rule. Both observers are thin dispatchers.
 */
class LayoutHandlePrefixer
{
    public const PREFIX = 'hyva_';

    /**
     * The Hyvä editor action runs inside an iframe with its own theme; it must
     * not get Hyvä-prefixed handles even when the host admin is rendering with
     * the Hyvä theme.
     */
    private const EXCLUDED_ACTION = 'hyva_admin_next_editor_index';

    public function __construct(
        private readonly CurrentTheme $currentTheme,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * True when the current request should have its layout handles prefixed.
     */
    public function shouldPrefix(): bool
    {
        if ($this->request->getFullActionName() === self::EXCLUDED_ACTION) {
            return false;
        }
        return $this->currentTheme->isHyvaAdminTheme();
    }

    /**
     * Add a `hyva_`-prefixed twin for every active runtime handle.
     */
    public function prefixRuntimeHandles(Layout $layout): void
    {
        foreach ($layout->getUpdate()->getHandles() as $handle) {
            if (!str_starts_with($handle, self::PREFIX)) {
                $layout->getUpdate()->addHandle(self::PREFIX . $handle);
            }
        }
    }

    /**
     * Add a `hyva_`-prefixed sibling for every `<update handle="X"/>` directive
     * in the loaded layout XML.
     */
    public function prefixXmlUpdates(LayoutElement $layoutXml): void
    {
        foreach ($layoutXml->xpath('/layouts/handle/update') as $update) {
            $clone = clone $update;
            $clone->setAttribute('handle', self::PREFIX . $update->getAttribute('handle'));
            $update->getParent()->appendChild($clone);
        }
    }
}
