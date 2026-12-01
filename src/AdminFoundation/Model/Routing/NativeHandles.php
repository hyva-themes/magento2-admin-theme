<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Routing;

use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;

class NativeHandles
{
    public const XML_PATH = 'admin/hyva_admin/native_handles';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly ProcessorFactory $updates,
        private readonly HyvaHandles $handles,
        private readonly array $defaultHandles = []
    ) {
    }

    public function contains(string $action): bool
    {
        if (in_array($action, $this->defaultHandles, true)) {
            return true;
        }
        $configured = trim((string) $this->config->getValue(self::XML_PATH));
        $handles = preg_split('/\s*[,\r\n]+\s*/', $configured, -1, PREG_SPLIT_NO_EMPTY);
        return in_array($action, $handles, true);
    }

    public function canRenderLayout(string $action, ThemeInterface $theme): bool
    {
        $update = $this->updates->create(['theme' => $theme]);
        $update->load([$action, ...$this->handles->for([$action], $action)]);
        return $update->asSimplexml()->xpath('.//uiComponent') === [];
    }
}
