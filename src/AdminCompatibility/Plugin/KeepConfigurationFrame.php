<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\RedirectTarget;
use Hyva\AdminCompatibility\Model\Routing\LegacyFrame;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\UrlInterface;
use Magento\Config\Block\System\Config\Edit;
use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Framework\Controller\Result\Redirect;

class KeepConfigurationFrame
{
    public function __construct(
        private readonly UrlInterface $backendUrl,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function afterGetSaveUrl(Edit $subject, string $url): string
    {
        return LegacyFrame::isRequested($subject->getRequest()) && $this->currentTheme->isSwitchedOn()
            ? LegacyFrame::addMarker($url) : $url;
    }

    public function afterExecute(Save $subject, mixed $result): mixed
    {
        if (!$result instanceof Redirect || !LegacyFrame::isRequested($subject->getRequest())
            || !$this->currentTheme->isSwitchedOn()
        ) {
            return $result;
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $target = parse_url(RedirectTarget::url($result));
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $edit = parse_url($this->backendUrl->getUrl(LegacyFrame::EDIT));
        if (!$target || !$edit) {
            return $result;
        }

        $route = explode('/key/', $edit['path'] ?? '', 2)[0];
        $route = rtrim($route, '/');
        if ($route !== ''
            && ($target['scheme'] ?? null) === ($edit['scheme'] ?? null)
            && ($target['host'] ?? null) === ($edit['host'] ?? null)
            && ($target['port'] ?? null) === ($edit['port'] ?? null)
            && str_starts_with(rtrim($target['path'] ?? '', '/') . '/', $route . '/')
        ) {
            $result->setUrl(LegacyFrame::addMarker(RedirectTarget::url($result)));
        }

        return $result;
    }
}
