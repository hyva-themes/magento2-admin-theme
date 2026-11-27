<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Widget\Model\Widget\Config;
use Magento\Widget\Model\WidgetFactory;

class InlineWidget implements ArgumentInterface
{
    public function __construct(
        private readonly WidgetBrowser $browser,
        private readonly WidgetFactory $widgets,
        private readonly Config $config,
        private readonly UrlInterface $urls
    ) {
    }

    public function getTypes(): array
    {
        return $this->browser->isAvailable() ? $this->widgets->create()->getWidgetsArray() : [];
    }

    public function forNewsletter(DataObject $config, bool $allowUnfiltered = false): array
    {
        $filters = $config->getData('widget_filters') ?? [];
        $email = is_array($filters) && in_array($filters['is_email_compatible'] ?? null, [true, 1, '1'], true);
        $all = $this->getTypes();
        if (!$all || !$config->getData('enabled') || !$config->getData('add_widgets')
            || (!$email && (!$allowUnfiltered || $filters !== []))
        ) {
            return [];
        }

        $skipped = (array) $config->getData('skip_widgets');
        $prepared = $email ? $this->widgets->create()->getWidgetsArray($filters) : $all;
        $types = array_filter($prepared, static fn (array $widget): bool => !in_array($widget['type'], $skipped, true));
        if (!$types) {
            return [];
        }

        $excluded = array_values(array_diff(array_column($all, 'type'), array_column($types, 'type')));
        return [
            'types' => $types,
            'options_url' => $this->urls->getUrl('hyva_admin_config/widget/options', $email ? ['email_compatible' => 1] : []),
            'legacy_url' => $this->urls->getUrl('hyva_admin_config/widget/index', $excluded
                ? ['skip_widgets' => $this->config->encodeWidgetsToQuery($excluded)] : []),
        ];
    }
}
