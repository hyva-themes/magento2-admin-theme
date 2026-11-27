<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Cms\Controller\Adminhtml as Cms;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;

class CmsBulkActions extends UiBulkActions
{
    private const ACTIONS = [
        'cms_page_listing' => [
            'delete' => ['cms/page/massDelete', Cms\Page\MassDelete::ADMIN_RESOURCE],
            'disable' => ['cms/page/massDisable', Cms\Page\MassDisable::ADMIN_RESOURCE],
            'enable' => ['cms/page/massEnable', Cms\Page\MassEnable::ADMIN_RESOURCE],
        ],
        'cms_block_listing' => [
            'delete' => ['cms/block/massDelete', Cms\Block\MassDelete::ADMIN_RESOURCE],
        ],
    ];

    public function translate(?UiComponentInterface $component, Columns $columns, string $namespace, array $contract): ?array
    {
        $id = $contract['id'];
        if (!$component instanceof MassAction || !$this->supports($component, $columns, $id)) {
            return [];
        }

        $definitions = self::ACTIONS[$namespace] ?? [];
        $fields = ListingInput::postFields($component, $namespace);
        $actions = [];
        foreach ($component->getConfiguration()['actions'] ?? [] as $config) {
            $name = $config['type'] ?? '';
            $definition = $definitions[$name] ?? null;
            if (!$definition || !empty($config['actionDisable']) || !$this->authorization->isAllowed($definition[1])
                || ($config['url'] ?? null) !== $this->urls->getUrl($definition[0])
                || ($config['component'] ?? null) !== 'uiComponent' || !$this->isText($config['label'] ?? null)
                || array_diff_key($config, array_flip(['type', 'url', 'label', 'confirm', 'actionDisable', 'component']))
            ) {
                continue;
            }
            $message = $config['confirm']['message'] ?? match ($name) {
                'enable' => __('Enable the selected pages?'),
                'disable' => __('Disable the selected pages?'),
                default => null,
            };
            if (!$this->isText($message)) {
                continue;
            }
            $actions[$name] = [
                'url' => $config['url'],
                'label' => $config['label'],
                'message' => $message,
                'option' => [],
                'fields' => $fields,
            ];
        }

        return $actions ? self::selection($id, $actions, $fields) : [];
    }
}
