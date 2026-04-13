<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes 2020-present. All rights reserved.
 * This product is licensed per Magento install
 * See https://hyva.io/license
 */
declare(strict_types=1);

namespace Hyva\AdminThemeNext\ViewModel\Backend;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Template;

class PageActions implements ArgumentInterface
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public function getButtons(Template $block): array
    {
        $buttons = [];

        foreach ($block->getLayout()->getChildBlocks($block->getNameInLayout()) as $childBlock) {
            $buttonItem = $childBlock->getData('button_item');
            if (!$buttonItem) {
                continue;
            }

            $data = is_array($buttonItem) ? $buttonItem : $buttonItem->getData();
            $label = (string)($data['label'] ?? '');
            if ($label === '') {
                continue;
            }

            $onClick = (string)($data['onclick'] ?? ($data['on_click'] ?? ''));
            $href = $this->extractHrefFromSetLocation($onClick);
            $isLink = $href !== null;

            $buttons[] = [
                'label' => $label,
                'id' => (string)($data['id'] ?? ''),
                'class' => $this->mapClasses((string)($data['class'] ?? '')),
                'is_link' => $isLink,
                'href' => $href ?? '',
                'onclick' => $isLink ? '' : $onClick,
            ];
        }

        return $buttons;
    }

    private function mapClasses(string $originalClass): string
    {
        if (stripos($originalClass, 'primary') !== false) {
            return 'btn btn-primary';
        }

        return 'btn btn-secondary';
    }

    private function extractHrefFromSetLocation(string $onClick): ?string
    {
        $matches = [];
        if (!preg_match("/^\\s*setLocation\\(\\s*'([^']+)'\\s*\\)\\s*;?\\s*$/", $onClick, $matches)) {
            return null;
        }

        return $matches[1] ?? null;
    }
}
