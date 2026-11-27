<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Newsletter;

use Magento\Framework\Filter\FilterInput;
use Magento\Framework\Validator\ValidatorChain;

class TemplateFilterInput extends FilterInput
{
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Matches an optional extension error without loading that extension.
    public static function isMissingErrorCodes(\Error $error): bool
    {
        return $error->getMessage() === 'Call to undefined method ' . ValidatorChain::class . '::getErrors()'
            && $error->getFile() === (new \ReflectionClass(FilterInput::class))->getFileName();
    }

    protected function _validateRule(array $validatorRule): void
    {
        try {
            parent::_validateRule($validatorRule);
        } catch (\Error $error) {
            $rule = $validatorRule[self::RULE];
            if (!self::isMissingErrorCodes($error) || empty($this->_invalidMessages[$rule])) {
                throw $error;
            }
            $this->_invalidErrors[$rule] = array_keys($this->_invalidMessages[$rule]);
        }
    }
}
