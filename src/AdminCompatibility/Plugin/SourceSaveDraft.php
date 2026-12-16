<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Hyva\AdminCompatibility\Model\Inventory\SourceDraft;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Backend\Model\Session;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventoryAdminUi\Controller\Adminhtml\Source\Save;
use Magento\InventoryApi\Api\SourceRepositoryInterface;

class SourceSaveDraft
{
    public function __construct(
        private readonly SourceDraft $draft,
        private readonly Session $session,
        private readonly InventorySources $inventory,
        private readonly SaveGuard $guard
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$this->guard->accepts($request, Save::ADMIN_RESOURCE)) {
            return $proceed();
        }

        $general = $request->getPostValue('general');
        $source = $general['source_code'] ?? null;
        $identity = $general['id_field_name'] ?? null;
        if (!is_array($general) || !is_string($source) || ($identity !== null && $identity !== 'source_code')) {
            return $proceed();
        }
        $code = $identity === 'source_code' ? $source : null;
        $flow = $code === null ? $this->draft->flow($request) : null;
        if (!$this->draft->matches($request, $code, $flow)) {
            return $proceed();
        }

        $previous = $this->session->getSourceFormData();
        $before = $this->guard->snapshot();
        $result = $proceed();
        if (!$result instanceof Redirect) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        if (!preg_match('~/inventory/source/(?:index|edit|new)(?:/|$)~i', $path)) {
            return $result;
        }

        if ($this->guard->succeeded($before)) {
            $this->draft->clear($code, $flow);
            return $result;
        }

        $saved = $this->session->getSourceFormData()['general'] ?? null;
        if (!is_array($saved) || $saved !== array_intersect_key($general, $saved)
            || array_diff_key($general, $saved, ['latitude' => true, 'longitude' => true])
            || !$this->guard->failed($before)
        ) {
            return $result;
        }
        if ($code !== null) {
            try {
                $this->inventory->get(SourceRepositoryInterface::class)->get($code);
            } catch (NoSuchEntityException) {
                $this->draft->clear($code, $flow);
                return $result;
            }
        }

        $this->draft->remember($code, $flow, $saved);
        $this->session->setSourceFormData($previous);
        $result->setUrl($this->draft->editUrl($code, $flow));

        return $result;
    }
}
