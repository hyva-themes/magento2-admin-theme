<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\SectionTranslatorInterface;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentInterface;

class Reviews implements SectionTranslatorInterface
{
    public const ACL = 'Magento_Review::reviews_all';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $url
    ) {
    }

    public function translate(?UiComponentInterface $section, array $source, Product $product): ?array
    {
        $config = $section?->getComponent('review_listing')?->getData('config') ?? [];
        if (($config['ns'] ?? '') !== 'review_listing'
            || ($config['externalProvider'] ?? '') !== 'review_listing.review_listing_data_source'
        ) {
            return null;
        }
        if (!$product->getId() || !$this->authorization->isAllowed(self::ACL)) {
            return ['omit' => true];
        }

        return [
            'template' => 'Hyva_AdminCompatibility::product/widgets/reviews.phtml',
            'data' => ['url' => $this->url->getUrl('hyva_admin_config/review/listing', ['id' => $product->getId()])],
        ];
    }
}
