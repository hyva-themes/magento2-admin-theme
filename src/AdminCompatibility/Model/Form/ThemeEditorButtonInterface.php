<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Block\Widget\Button\Item;
use Magento\Theme\Model\Theme;

interface ThemeEditorButtonInterface
{
    /**
     * The native control for one toolbar button of the theme editor, rendered in its save bar inside the editor form:
     * ['template' => 'Vendor_Module::file.phtml', 'data' => [...]], the data passed to the template as `button`.
     * A dialog with its own form belongs in the `hyva.admin.theme.edit.after` container, outside the editor form.
     * Return null to keep the page on Magento.
     *
     * @return array{template: string, data: array}|null
     */
    public function translate(Item $button, Theme $theme): ?array;
}
