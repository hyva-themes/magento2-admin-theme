<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\ProductAttribute\Form as ProductAttributeForm;
use Magento\Eav\Block\Adminhtml\Attribute\Edit\Options\AbstractOptions;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * The "Manage Label / Options" tab of a custom attribute editor (Magento\Eav\Block\Adminhtml\Attribute\Edit\Options\
 * AbstractOptions with Magento's Labels and Options blocks), shown with the product attribute editor's own store view
 * labels, option list and script, which post `frontend_label[<store>]` and `serialized_options` as Magento's do.
 * That script also posts the form to the editor's validation URL before saving.
 */
class AttributeOptionsTab implements LegacyTabAdapterInterface
{
    public const HANDLE = 'hyva_admin_discovered_legacy_attribute_options';
    private const TEMPLATES = [
        'labels' => 'Magento_Catalog::catalog/product/attribute/labels.phtml',
        'options' => 'Magento_Catalog::catalog/product/attribute/options.phtml',
    ];

    public function __construct(private readonly ProductAttributeForm $attributes)
    {
    }

    public function translate(AbstractBlock $tab, string $label, LegacyFormElements $elements): array
    {
        $reject = static fn () => new LegacyFormRejected('form.legacy.tab_content', ['tab' => (string) $tab->getNameInLayout()]);
        if (!$tab instanceof AbstractOptions
            || array_diff((array) $tab->getChildNames(), [$tab->getNameInLayout() . '.labels', $tab->getNameInLayout() . '.options'])
        ) {
            throw $reject();
        }
        foreach (self::TEMPLATES as $alias => $template) {
            // The product attribute editor reads these blocks as Magento's own templates show them.
            if (($tab->getChildBlock($alias) ?: null)?->getTemplate() !== $template) {
                throw $reject();
            }
        }
        $options = $tab->getChildBlock('options');
        $attribute = is_object($options) ? \Closure::bind(fn () => $this->getAttributeObject(), $options, $options::class)() : null;
        $fields = is_object($attribute)
            ? $this->attributes->optionFields($options, $tab->getChildBlock('labels'), (string) ($attribute->getFrontendInput() ?: 'text'))
            : null;
        if ($fields === null) {
            throw $reject();
        }
        return [
            'groups' => [['label' => $label, 'fields' => [...$fields['labels'], $fields['options']]]],
            'hidden' => [],
            'handles' => [self::HANDLE],
            'typeHidden' => [],
            'ownValidation' => true,
        ];
    }
}
