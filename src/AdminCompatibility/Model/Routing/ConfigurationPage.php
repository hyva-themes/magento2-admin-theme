<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;

class ConfigurationPage implements RouteCapabilityInterface
{
    public const EDIT_ACTION = 'adminhtml_system_config_edit';

    public function __construct(private readonly Structure $structure)
    {
    }

    public function prepare(RequestInterface $request): bool
    {
        if (LegacyFrame::isRequested($request)) {
            return false;
        }

        try {
            $section = $request->getParam('section');
            if ($section !== null && $section !== '') {
                if (!is_string($section) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $section)) {
                    return false;
                }
                $element = $this->structure->getElement($section);
                return $element instanceof Section && $element->isVisible();
            }

            foreach ($this->structure->getTabs() as $tab) {
                foreach ($tab->getChildren() as $item) {
                    $request->setParam('section', $item->getId());
                    return true;
                }
            }
        } catch (LocalizedException) {
            return false;
        }

        return false;
    }
}
