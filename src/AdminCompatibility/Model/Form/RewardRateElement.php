<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Note;
use Magento\Reward\Block\Adminhtml\Reward\Rate\Edit\Form\Renderer\Rate as RateRenderer;

/**
 * The "Rate" control of Adobe Commerce's reward exchange rate form (Magento_Reward).
 *
 * Its renderer (Magento\Reward\Block\Adminhtml\Reward\Rate\Edit\Form\Renderer\Rate with rate.phtml) draws two text
 * inputs, rate[value] and rate[equal_value], filled from the rate's fields the element names. The rate's own
 * validation runs in Magento's validation controller, which the native form calls before saving.
 */
class RewardRateElement implements LegacyElementAdapterInterface
{
    private const RENDERER = RateRenderer::class;
    private const TEMPLATE = 'Magento_Reward::rate/form/renderer/rate.phtml';

    public function translate(AbstractElement $element, LegacyFormElements $elements): ?array
    {
        $renderer = $element->getRenderer();
        $form = $element->getForm();
        if (!$element instanceof Note || !$renderer || $elements->className($renderer) !== self::RENDERER
            || !in_array($renderer->getTemplate(), [self::TEMPLATE, 'rate/form/renderer/rate.phtml'], true)
            || !$form || $form->getFieldNameSuffix() !== 'rate'
            || $element->getBeforeElementHtml() || $element->getAfterElementHtml() || $element->getNote()
        ) {
            return null;
        }
        $renderer->setElement($element);
        $value = $renderer->getValue();
        $equal = $renderer->getEqualValue();
        if ((!is_scalar($value) && $value !== null) || (!is_scalar($equal) && $equal !== null)) {
            return null;
        }

        return [
            $this->input('rate-value', 'rate[value]', (string) $element->getLabel(), (string) $value),
            $this->input('rate-equal-value', 'rate[equal_value]', (string) __('upper boundary'), (string) $equal),
        ];
    }

    private function input(string $id, string $name, string $label, string $value): array
    {
        return [
            'id' => 'legacy-form-' . $id,
            'name' => $name,
            'scope' => $name,
            'scopeLabel' => '',
            'label' => $label,
            'notice' => '',
            'type' => 'text',
            'value' => $value,
            'options' => [],
            'required' => false,
            'disabled' => false,
            'validation' => [],
            'omitUntouched' => false,
        ];
    }
}
