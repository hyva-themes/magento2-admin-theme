<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Design\ThemeInterface;
use Psr\Log\LoggerInterface;

class OrderConfigurationPage
{
    public const HANDLE = 'hyva_admin_order_configuration';
    public const PRODUCT = 'hyva_order_product';
    public const ITEM = 'hyva_order_item';
    public const ACTIVITY_GROUP = 'hyva_order_activity_group';
    public const ACTIVITY_ITEM = 'hyva_order_activity_item';

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderProductConfiguration $configuration,
        private readonly OrderCustomerActivity $activity,
        private readonly OrderCustomerActivityConfigurationAction $activityConfiguration,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepare(Http $request, ThemeInterface $theme): ?array
    {
        try {
            $id = $request->getParam(self::PRODUCT);
            $itemId = $request->getParam(self::ITEM);
            $group = $request->getParam(self::ACTIVITY_GROUP);
            $activityId = $request->getParam(self::ACTIVITY_ITEM);
            if (count(array_filter([$id, $itemId, $activityId], static fn ($value) => $value !== null)) !== 1
                || !$this->validId($id ?? $itemId ?? $activityId)
                || ($activityId === null ? $group !== null : !is_string($group))
                || !($quote = $this->context->getQuote())
            ) {
                return null;
            }
            $item = $itemId === null ? null : $quote->getItemById((int) $itemId);
            if ($itemId !== null && (!$item || $item->getParentItemId())) {
                return null;
            }
            $source = $activityId !== null
                ? $this->activity->configurationSource($quote, $theme, $group, (int) $activityId)
                : null;
            $product = $activityId === null
                ? $this->configuration->find((int) ($id ?? $item->getProductId()), $quote)
                : ($source['product'] ?? null);
            if (!$product) {
                return null;
            }
            $prepared = $this->configuration->prepare($product, $quote, $theme, $source['saved'] ?? $item?->getBuyRequest());
            return $prepared === null ? null : $this->context->requestContext($quote) + $prepared + [
                'stage' => 'configure',
                'id' => (int) ($itemId ?? $id ?? $activityId), 'name' => (string) $product->getName(),
                'qty' => $source['qty'] ?? ($item ? (float) $item->getQty() : 1),
                'operation' => $source ? OrderCustomerActivityConfigurationAction::OPERATION : ($item ? 'configure_update' : 'configure_add'),
                'activityGroup' => $group,
                'fileRevision' => $source ? $this->activityConfiguration->fileRevision($source) : null,
                'back' => $this->context->url(),
            ];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento order product configuration.', ['exception' => $error]);
            return null;
        }
    }

    private function validId(mixed $id): bool
    {
        return (is_string($id) || is_int($id)) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $id);
    }
}
