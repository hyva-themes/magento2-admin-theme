<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Framework\App\State;
use Magento\Framework\Data\Form\Element\AbstractElement;

class WorkflowType implements FieldRendererInterface
{
    public function __construct(private readonly State $state)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): array
    {
        if ($this->state->getMode() === State::MODE_PRODUCTION) {
            $field['readonly'] = true;
            $field['canInherit'] = false;
        }

        return $field;
    }
}
