<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;

class BaseCurrency implements FieldRendererInterface
{
    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): array
    {
        $field['visible'] = $form->getScope() !== PreparedForm::SCOPE_WEBSITES
            || (int) $this->config->getValue(Store::XML_PATH_PRICE_SCOPE, ScopeInterface::SCOPE_STORE)
                !== Store::PRICE_SCOPE_GLOBAL;

        return $field;
    }
}
