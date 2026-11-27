<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\ViewModel;

use Hyva\AdminCompatibility\Model\Config\PaymentSection;
use Hyva\AdminCompatibility\Model\Routing\ConfigurationPage;
use Hyva\AdminImprovements\Model\Config\SearchAccess;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class ConfigurationSearch implements ArgumentInterface
{
    public function __construct(
        private readonly SearchAccess $access,
        private readonly Http $request,
        private readonly UrlInterface $url
    ) {
    }

    public function getUrl(): ?string
    {
        if (!$this->access->isAllowed()) {
            return null;
        }

        $scope = [];
        if ($this->request->getFullActionName() === ConfigurationPage::EDIT_ACTION) {
            foreach (['website', 'store'] as $name) {
                $value = $this->request->getParam($name);
                if ((is_string($value) || is_int($value)) && $value) {
                    $scope[$name] = (string) $value;
                }
            }
            if ($this->request->getParam('section') === 'payment') {
                $scope += PaymentSection::getCountryParameters($this->request);
            }
        }

        return $this->url->getUrl('hyva_admin_config/search/index', $scope);
    }
}
