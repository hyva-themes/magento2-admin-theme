<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Block\Adminhtml\System\Config;

use Magento\Framework\Data\Form\Element\AbstractElement;

/** Custom frontend model: the stock input plus a badge. */
class Badge extends \Magento\Config\Block\System\Config\Form\Field
{
    protected function _getElementHtml(AbstractElement $element)
    {
        return parent::_getElementHtml($element) . '<span class="claude-tmp-badge" data-claude-tmp-badge>Claude Tmp badge</span>';
    }
}
