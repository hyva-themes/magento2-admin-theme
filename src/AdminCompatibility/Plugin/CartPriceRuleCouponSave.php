<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\CartPriceRule\CouponDraft;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Model\AbstractModel;
use Magento\SalesRule\Model\Coupon;
use Magento\SalesRule\Model\ResourceModel\Coupon as CouponResource;
use Psr\Log\LoggerInterface;

class CartPriceRuleCouponSave
{
    public function __construct(
        private readonly Http $request,
        private readonly CouponDraft $draft,
        private readonly LoggerInterface $logger,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function aroundSave(CouponResource $resource, callable $proceed, AbstractModel $coupon): mixed
    {
        try {
            return $proceed($coupon);
        } catch (AlreadyExistsException $error) {
            if ($coupon instanceof Coupon && $coupon->getIsPrimary() && $this->request->isPost()
                && $this->request->getFullActionName() === 'sales_rule_promo_quote_save'
                && $this->currentTheme->isSwitchedOn()
            ) {
                $post = $this->request->getPostValue();
                $code = is_array($post) ? ($post['coupon_code'] ?? null) : null;
                if (is_string($code) && trim($code) === $coupon->getCode()) {
                    try {
                        $this->draft->capture($post);
                    } catch (\Throwable $exception) {
                        $this->logger->warning('Hyvä Admin could not keep the rejected cart price rule.', ['exception' => $exception]);
                    }
                }
            }
            throw $error;
        }
    }
}
