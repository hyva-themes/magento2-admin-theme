<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * The declarations a compatibility module makes in etc/adminhtml/di.xml for the theme editor
 * (Content > Design > Themes > edit). Extra tabs are declared as `tabs` on LegacyFormExtensions, keyed by tab class.
 */
class ThemeEditorExtensions
{
    /**
     * @param array<string, array{ignore?: bool}> $fields elements of the General tab beyond Magento's, keyed by element
     *        ID: ['ignore' => true] drops a display-only element without an input name
     * @param array<string, ThemeEditorButtonInterface> $buttons toolbar buttons beyond back, save, save and continue,
     *        reset and delete, keyed by button key ("<button id>_button")
     */
    public function __construct(
        private readonly array $fields = [],
        private readonly array $buttons = []
    ) {
    }

    public function ignoresField(string $id): bool
    {
        return !empty($this->fields[$id]['ignore']);
    }

    public function button(string $key): ?ThemeEditorButtonInterface
    {
        $adapter = $this->buttons[$key] ?? null;
        return $adapter instanceof ThemeEditorButtonInterface ? $adapter : null;
    }
}
