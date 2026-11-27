<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Observer;

use Hyva\AdminCompatibility\Model\Product\VariationMediaStage;
use Magento\Catalog\Controller\Adminhtml\Product\Gallery\Upload;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class RecordVariationMediaUpload implements ObserverInterface
{
    public function __construct(private readonly VariationMediaStage $media)
    {
    }

    public function execute(Observer $observer): void
    {
        $action = $observer->getEvent()->getData('action');
        $request = $action instanceof Upload ? $action->getRequest() : null;
        $reference = $request instanceof Http ? $request->getPostValue(VariationMediaStage::FIELD) : null;
        $file = $observer->getEvent()->getData('result')['file'] ?? null;
        if (is_string($reference) && is_string($file)) {
            $this->media->record($reference, $file . '.tmp');
        }
    }
}
