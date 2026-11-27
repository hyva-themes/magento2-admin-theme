<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Newsletter;

use Hyva\AdminCompatibility\ViewModel\InlineWidget;
use Hyva\AdminCompatibility\ViewModel\MediaPicker;
use Hyva\AdminCompatibility\ViewModel\VariablePicker;
use Magento\Framework\Data\Form\Element\Editor;

class SourceControls
{
    public function __construct(
        private readonly InlineWidget $widgets,
        private readonly MediaPicker $media,
        private readonly VariablePicker $variables
    ) {
    }

    public function prepare(Editor $editor, bool $unfilteredWidgets = false): array
    {
        $config = $editor->getConfig();
        if (!$config->getData('enabled') || $editor->getDisabled()) {
            return [];
        }

        $media = $config->getData('add_images') && $config->getData('files_browser_window_url')
            ? $this->media->getConfig($this->media->getStoreId($config->getData('store_id'))) : null;
        $variableUrl = $config->getData('add_variables')
            ? $editor->getPluginConfigOptions('magentovariable', 'url') : '';

        return [
            'widgets' => $this->widgets->forNewsletter($config, $unfilteredWidgets),
            'media' => $media,
            'variableUrl' => $variableUrl && $variableUrl === $this->variables->getUrl() ? $variableUrl : '',
        ];
    }
}
