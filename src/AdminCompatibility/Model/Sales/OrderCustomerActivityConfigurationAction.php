<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Framework\View\DesignInterface;

class OrderCustomerActivityConfigurationAction
{
    public const OPERATION = 'customer_activity_configure';
    public const FILE_REVISION = 'wishlist_file_revision';

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderCustomerActivity $activity,
        private readonly OrderProductConfiguration $configuration,
        private readonly AuthorizationInterface $authorization,
        private readonly DesignInterface $design,
        private readonly Serialize $serializer
    ) {
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        $group = $raw['activity_group'] ?? null;
        $id = $raw['item_id'] ?? null;
        $qty = $raw['qty'] ?? null;
        if (($raw['operation'] ?? null) !== self::OPERATION
            || !in_array($group, ['wishlist', 'compared', 'pcompared', 'pviewed'], true)
            || !is_string($id) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $id)
            || !is_string($qty) || !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,4})?\z/', $qty) || (float) $qty <= 0
            || !$this->authorization->isAllowed('Magento_Customer::customer')
            || ($group === 'wishlist' && !$this->authorization->isAllowed('Magento_Customer::manage'))
            || !($quote = $this->context->getQuote()) || !$quote->getCustomerId()
        ) {
            return null;
        }

        $theme = $this->design->getDesignTheme();
        $source = $this->activity->configurationSource($quote, $theme, $group, (int) $id);
        if (!$source) {
            return null;
        }

        $product = $source['product'];
        $configuration = $this->configuration->prepare($product, $quote, $theme, $source['saved']);
        if ($configuration === null) {
            return null;
        }
        $wishlist = null;
        if ($group === 'wishlist') {
            $wishlistId = (int) ($source['wishlistId'] ?? 0);
            if (($source['removeId'] ?? null) !== (int) $id || $wishlistId <= 0) {
                return null;
            }
            $wishlist = [
                'quoteId' => (int) $quote->getId(), 'itemId' => (int) $id,
                'wishlistId' => $wishlistId, 'productId' => (int) $product->getId(),
                'files' => $source['files'],
                'fileSourceOptions' => $source['fileSourceOptions'],
                'sourceQuantity' => $source['qty'],
            ];
        }

        $revision = $this->fileRevision($source);
        $submittedRevision = $raw[self::FILE_REVISION] ?? null;
        if ($revision !== $submittedRevision) {
            throw new InputException(__('The wish-list attachment changed. Open the configuration again.'));
        }
        $submitted = array_diff_key($raw, array_fill_keys([
            OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'activity_group', 'item_id', 'qty', self::FILE_REVISION,
        ], true));
        $configuration = $this->configuration->payload($configuration, $submitted, $request->getFiles()->toArray());
        if ($wishlist !== null && isset($configuration['super_group'])) {
            $wishlist['groupedQuantities'] = array_filter(array_map('floatval', $configuration['super_group']));
        }

        return [
            'post' => [
                'add_product' => (string) $product->getId(),
                'reset_shipping' => '1',
                'qty' => isset($configuration['super_group']) ? '1' : $qty,
            ] + $configuration,
            'wishlist' => $wishlist,
        ];
    }

    public function fileRevision(array $source): ?string
    {
        $options = $source['fileSourceOptions'] ?? [];
        if (!$options) {
            return null;
        }
        ksort($options);
        return hash('sha256', $this->serializer->serialize([$source['wishlistId'], $source['removeId'], $source['qty'], $options]));
    }
}
