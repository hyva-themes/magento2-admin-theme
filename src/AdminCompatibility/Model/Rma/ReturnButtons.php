<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Rma;

use Magento\Backend\Block\Widget\Button\Item;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Container;
use Magento\Framework\View\LayoutInterface;

/**
 * The toolbar of a Returns form container, as native actions with Magento's own URLs.
 *
 * Each stock button shape becomes one action: a location (Back, Print, Reset, Cancel), a confirmed location
 * (Close) or a submit of the return form (Save, Save and Continue Edit, Submit Returns). A button of another shape,
 * or one another block adds to the page toolbar, rejects the page.
 */
class ReturnButtons
{
    private const LOCATION = "~\\AsetLocation\\('([^'\\\\]+)'\\);?\\z~";
    private const CONFIRM = "~\\AconfirmSetLocation\\('((?:[^'\\\\]|\\\\.)*)',\\s*'([^'\\\\]+)'\\);?\\z~";
    private const SUBMIT_EVENTS = ['save' => 'submit', 'saveAndContinueEdit' => 'continue'];

    /**
     * @return list<array{kind: string, label: string, url?: string, message?: string, primary?: bool}>
     * @throws ReturnRejected
     */
    public function translate(LayoutInterface $layout, Container $container, string $formId, string $currentUrl): array
    {
        foreach ($layout->getAllBlocks() as $block) {
            if ($block instanceof ToolbarButton && $block->getContext() !== $container) {
                throw new ReturnRejected('rma.button', ['block' => (string) $block->getNameInLayout()]);
            }
        }
        $list = (new \ReflectionClass(Container::class))->getProperty('buttonList')->getValue($container);
        $actions = [];
        foreach ($list->getItems() as $level) {
            foreach ($level as $id => $item) {
                if (!$item instanceof Item || $item->isDeleted() || !$container->canRender($item)) {
                    continue;
                }
                $actions[] = $this->action((string) $id, $item, $formId, $currentUrl);
            }
        }
        return $actions;
    }

    /**
     * @throws ReturnRejected
     */
    private function action(string $id, Item $item, string $formId, string $currentUrl): array
    {
        $label = trim((string) $item->getLabel());
        $onclick = trim((string) $item->getOnclick());
        $data = $item->getData('data_attribute');
        $context = ['button' => $id];
        if ($label === '' || $item->getDisabled() || $item->getData('sub_buttons') || $item->getData('options')) {
            throw new ReturnRejected('rma.button', $context);
        }
        if ($data !== null && $data !== []) {
            $init = is_array($data) ? ($data['mage-init']['button'] ?? null) : null;
            if ($onclick !== '' || !is_array($data) || count($data) !== 1 || !is_array($init)
                || array_diff_key($init, ['event' => true, 'target' => true])
                || ($init['target'] ?? '') !== '#' . $formId || !isset(self::SUBMIT_EVENTS[$init['event'] ?? ''])
            ) {
                throw new ReturnRejected('rma.button', $context);
            }
            return ['kind' => self::SUBMIT_EVENTS[$init['event']], 'label' => $label,
                'primary' => $init['event'] === 'save'];
        }
        if ($onclick === 'setLocation(window.location.href)') {
            return ['kind' => 'link', 'label' => $label, 'url' => $currentUrl];
        }
        if (preg_match(self::LOCATION, $onclick, $match) === 1) {
            return ['kind' => $id === 'back' ? 'back' : 'link', 'label' => $label, 'url' => $match[1]];
        }
        if (preg_match(self::CONFIRM, $onclick, $match) === 1) {
            // Magento's escapeJs writes \uXXXX escapes, which stripcslashes does not know.
            $message = (string) preg_replace_callback(
                '~\\\\u([0-9a-fA-F]{4})~',
                static fn (array $code): string => mb_chr((int) hexdec($code[1]), 'UTF-8'),
                $match[1]
            );
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento's escaped confirmation text for display.
            $message = html_entity_decode(stripcslashes($message), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return ['kind' => 'confirm', 'label' => $label, 'url' => $match[2], 'message' => $message];
        }
        throw new ReturnRejected('rma.button', $context);
    }
}
