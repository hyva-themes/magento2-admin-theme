<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\ProductBulkAttribute\Draft;
use Hyva\AdminCompatibility\Model\ProductBulkAttribute\Selection;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Hyva\AdminCompatibility\Model\Routing\ProductBulkAttributePage;
use Magento\Catalog\Controller\Adminhtml\Product\Action\Attribute\Save;
use Magento\Framework\Bulk\BulkManagementInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;

class ProductBulkAttributeDraftRecovery
{
    private bool $capturing = false;
    private bool $scheduleAttempted = false;

    public function __construct(
        private readonly Selection $selection,
        private readonly Draft $draft,
        private readonly ManagerInterface $messages
    ) {
    }

    public function aroundExecute(Save $controller, callable $proceed)
    {
        $request = $controller->getRequest();
        $post = $request->getPostValue();
        $fingerprint = $post[Selection::PARAM] ?? null;
        if (!is_string($fingerprint) || !empty($post['inventory']) || empty($post['attributes'])) {
            return $proceed();
        }

        $ids = $this->selection->getIds();
        $store = (int) $request->getParam('store', 0);
        $before = $this->messages->getMessages()->getItemsByType(MessageInterface::TYPE_ERROR);
        $this->capturing = true;
        $this->scheduleAttempted = false;
        try {
            $result = $proceed();
        } finally {
            $this->capturing = false;
        }

        if (!$result instanceof Redirect) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        if (!preg_match('~/catalog/product/index(?:/|$)~i', $path)) {
            return $result;
        }
        if ($this->scheduleAttempted || $this->selection->getIds() !== $ids) {
            return $result;
        }
        $errors = $this->messages->getMessages()->getItemsByType(MessageInterface::TYPE_ERROR);
        foreach ($errors as $error) {
            if (!in_array($error, $before, true) && ($token = $this->draft->remember($fingerprint, $post)) !== null) {
                $result->setPath(ProductBulkAttributePage::ROUTE . 'edit', [
                    'store' => $store, '_query' => [Draft::TOKEN => $token],
                ]);
                break;
            }
        }

        return $result;
    }

    public function beforeScheduleBulk(BulkManagementInterface $management): void
    {
        if ($this->capturing) {
            $this->scheduleAttempted = true;
        }
    }
}
