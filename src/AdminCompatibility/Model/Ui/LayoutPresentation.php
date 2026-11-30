<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Ui;

use Magento\Backend\Block\Admin\Formkey;
use SimpleXMLElement;

class LayoutPresentation
{
    public const HEAD_DIRECTIVES = ['css', 'title', 'meta', 'link', 'attribute', 'remove'];

    public function isSharedElement(SimpleXMLElement $node): bool
    {
        $tag = $node->getName();
        $name = (string) $node['name'];
        if ($tag === 'referenceBlock' && count($node->attributes()) === 1 && in_array($name, ['menu', 'page.title'], true)) {
            $method = $name === 'menu' ? 'setActive' : 'setTitleClass';
            return $node->count() === 1 && isset($node->action) && (string) $node->action['method'] === $method
                && $node->action->count() === 1 && isset($node->action->argument);
        }
        if ($tag === 'block' && $name === 'formkey' && $node->count() === 0) {
            return (string) $node['class'] === Formkey::class
                && (string) $node['template'] === 'Magento_Backend::admin/formkey.phtml';
        }
        return in_array($tag, ['referenceBlock', 'referenceContainer'], true)
            && ($name === 'hyva.admin.grid' || str_starts_with($name, 'hyva.admin.grid.'))
            && !isset($node['remove']) && !isset($node['display']);
    }
}
