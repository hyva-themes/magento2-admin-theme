<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\DataObject;
use Magento\GiftCardAccount\Block\Adminhtml\System\Config\Generate;

/**
 * Gift Card Accounts **Generate**: posts to Magento's code pool action after confirmation and shows the pool usage.
 *
 * Generation uses the saved settings, so the button is unavailable once a setting in the same group changes.
 */
class GiftCardPoolGenerate implements FieldRendererInterface
{
    private const RESOURCE = 'Magento_GiftCardAccount::customer_giftcardaccount';

    public function __construct(
        private readonly UrlInterface $url,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        $group = $element->getContainer();
        $usage = $renderer instanceof Generate ? $renderer->getUsage() : null;
        if (!$usage instanceof DataObject || !$group) {
            return null;
        }
        $allowed = $this->authorization->isAllowed(self::RESOURCE);

        return array_replace($field, [
            'type' => 'action',
            'controlBlock' => 'postAction',
            'label' => __('Generate'),
            'scopeLabel' => '',
            'canInherit' => false,
            'allowed' => $allowed,
            'status' => __(
                'Code Pool used: %1% (free %2 of %3 total).',
                (float) $usage->getPercent(),
                (int) $usage->getFree(),
                (int) $usage->getTotal()
            ),
            'widget' => $allowed ? [
                'kind' => 'postAction',
                'url' => $this->url->getUrl('adminhtml/giftcardaccount/generate'),
                'confirm' => (string) __('Are you sure you want to continue without saving your changes?'),
                'changedWithin' => (string) $group->getHtmlId(),
            ] : [],
        ]);
    }
}
