<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Form;

use Magento\Backend\Block\Template;
use Magento\Framework\View\Element\AbstractBlock;

class Toolbar extends Template
{
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Attaches itself through the editor layout.
    public static function forLegacyEditor(AbstractBlock $editor): self
    {
        $toolbar = $editor->getChildBlock('toolbar');
        if ($toolbar instanceof self) {
            return $toolbar;
        }

        $layout = $editor->getLayout();
        $editorName = $editor->getNameInLayout();
        $name = $editorName . '.toolbar';
        $toolbar = $layout->addBlock(self::class, $name, $editorName, 'toolbar')
            ->setTemplate('Hyva_AdminCompatibility::toolbar/frame.phtml')
            ->setData('hook', 'legacy-form')
            ->setData('dirty_source', '[data-legacy-edit-state]');
        $identity = $name . '.identity';
        $layout->addBlock(Template::class, $identity, $name, 'identity')
            ->setTemplate('Hyva_AdminCompatibility::toolbar/identity.phtml');
        $layout->addBlock(Template::class, $name . '.metadata', $identity, 'metadata')
            ->setTemplate('Hyva_AdminCompatibility::form/toolbar/metadata.phtml');
        $layout->addBlock(Template::class, $name . '.actions', $name, 'actions')
            ->setTemplate('Hyva_AdminCompatibility::form/toolbar/actions.phtml');

        return $toolbar;
    }

    /**
     * The toolbar's hook, which names its data-{hook}-* attributes and IDs: lowercased, or '' unless it is a plain
     * name, so a hook can never add attributes whichever escaper prints it.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A pure check the toolbar templates share.
    public static function hook(mixed $hook): string
    {
        $hook = is_scalar($hook) ? strtolower((string) $hook) : '';

        return preg_match('/\A[a-z][a-z0-9_-]*\z/', $hook) ? $hook : '';
    }

    public function getEditor(): AbstractBlock
    {
        return $this->getParentBlock();
    }

    public function getPresentation(): array
    {
        return $this->getData('presentation') ?? [];
    }
}
