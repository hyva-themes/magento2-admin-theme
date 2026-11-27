<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\Config;

use Magento\Config\Model\Config\Structure\Data;
use Magento\Framework\AuthorizationInterface;

class SearchAccess
{
    public const RESOURCE = 'Magento_Config::config';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Data $structure
    ) {
    }

    public function isAllowed(): bool
    {
        if ($this->authorization->isAllowed(self::RESOURCE)) {
            return true;
        }

        foreach ($this->structure->get('sections', []) as $section) {
            $resource = $section['resource'] ?? '';
            if ($resource !== '' && !empty($section['tab']) && $this->authorization->isAllowed($resource)) {
                return true;
            }
        }

        return false;
    }
}
