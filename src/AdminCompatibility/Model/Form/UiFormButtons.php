<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;

class UiFormButtons
{
    public function __construct(
        private readonly ButtonProviderFactory $providers,
        private readonly AuthorizationInterface $authorization,
        private readonly PreparedAdminAction $actions,
        private readonly UrlInterface $urls
    ) {
    }

    public function translate(array $buttons, string $namespace, string $saveUrl): ?array
    {
        $result = ['continueUrl' => '', 'reset' => false, 'deletePost' => null];
        foreach ($buttons as $name => $declaration) {
            if (!is_array($declaration) && !is_string($declaration)) {
                return null;
            }
            $button = is_string($declaration) ? $this->providers->create($declaration)->getButtonData() : $declaration;
            // A button declared in the form's XML names a route path (<url path="*/*/"/>), which Magento's
            // UI context turns into the address when it renders the toolbar.
            if (is_array($declaration) && is_string($button['url'] ?? null) && $button['url'] !== ''
                && !str_starts_with($button['url'], '/') && !str_contains($button['url'], '://')
            ) {
                $button['url'] = $this->urls->getUrl($button['url']);
            }
            if (!$button) {
                continue;
            }
            $resource = $button['aclResource'] ?? null;
            if ($resource !== null && (!is_string($resource) || $resource === '')) {
                return null;
            }
            if ($resource !== null && !$this->authorization->isAllowed($resource)) {
                continue;
            }
            $translation = $this->translateButton($name, $button, $namespace, $saveUrl);
            if ($translation === null) {
                return null;
            }
            if (isset($translation['link'])) {
                $result['links'][] = $translation['link'];
            } else {
                $result = array_replace($result, $translation);
            }
        }

        return isset($result['saveLabel']) ? $result : null;
    }

    private function translateButton(string|int $name, array $button, string $namespace, string $saveUrl): ?array
    {
        $label = $button['label'] ?? null;
        // A button declared in the form's XML also carries its own name.
        if (($button['name'] ?? $name) !== $name) {
            return null;
        }
        unset($button['name']);
        if ((!is_string($label) && !$label instanceof Phrase) || (string) $label === ''
            || array_diff(array_keys($button), ['label', 'on_click', 'url', 'class', 'sort_order', 'data_attribute', 'aclResource'])
        ) {
            return null;
        }
        $label = (string) $label;
        $click = $button['on_click'] ?? null;
        $data = $button['data_attribute'] ?? [];
        $url = $button['url'] ?? null;

        if ($name === 'back' && !$data && ($url === null || $click === null)) {
            $url ??= $this->actions->getNavigationUrl($click);
            return is_string($url) && $this->isAllowedAction($url, 'GET')
                ? ['backUrl' => $url, 'backLabel' => $label] : null;
        }
        if (!in_array($name, ['back', 'delete', 'reset', 'save', 'save_and_continue'], true)
            && !$data && ($url === null || $click === null)
        ) {
            $url ??= $this->actions->getNavigationUrl($click);
            return is_string($url) && $this->isAllowedAction($url, 'GET')
                ? ['link' => ['label' => $label, 'url' => $url]] : null;
        }
        if ($url !== null) {
            return null;
        }
        // Magento's form button adapter also resets the form from a plain button whose id is "reset".
        if ($name === 'reset' && (($click === 'location.reload();' && !$data)
            || ($click === null && ($data === ['mage-init' => ['button' => ['event' => 'reset']]] || $data === [])))
        ) {
            return ['reset' => true];
        }
        if ($name === 'delete' && !$data) {
            return $this->translateDelete($label, $click);
        }
        if ($click !== null || !is_array($data)) {
            return null;
        }
        // Magento's form button adapter also saves the form from a plain button whose id is "save".
        if ($name === 'save' && ($data === [] || $this->isSaveAction($data, $namespace, true))) {
            return ['saveLabel' => $label];
        }
        if ($name === 'save_and_continue' && $this->isSaveAction($data, $namespace, false)) {
            $url = rtrim($saveUrl, '/') . '/back/edit/';
            return $this->isAllowedAction($url, 'POST') ? ['continueUrl' => $url, 'continueLabel' => $label] : null;
        }

        return null;
    }

    private function isSaveAction(array $data, string $namespace, bool $redirect): bool
    {
        if (($data['form-role'] ?? 'save') !== 'save') {
            return false;
        }
        unset($data['form-role']);
        foreach ($redirect ? ['save'] : ['saveAndContinueEdit', 'saveAndContinue'] as $event) {
            if ($data === ['mage-init' => ['button' => ['event' => $event]]]) {
                return true;
            }
        }
        return $data === ['mage-init' => ['buttonAdapter' => ['actions' => [[
            'targetName' => $namespace . '.' . $namespace,
            'actionName' => 'save',
            'params' => [$redirect],
        ]]]]];
    }

    private function translateDelete(string $label, mixed $handler): ?array
    {
        $literal = '\'((?:[^\'\x22\x5c\x00-\x1f]|\x5cu[0-9a-fA-F]{4})+)\'';
        if (!is_string($handler) || !preg_match(
            '~\AdeleteConfirm\(\s*' . $literal . '\s*,\s*' . $literal
            . '(?:\s*,\s*\{(?:"data"|data):\s*\{\}\})?\s*\);?\z~D',
            $handler,
            $matches
        )) {
            return null;
        }
        [, $prompt, $url] = $matches;
        $prompt = json_decode('"' . $prompt . '"', true);
        $url = json_decode('"' . $url . '"', true);
        if (!is_string($prompt) || !is_string($url) || !$this->isAllowedAction($url, 'POST')) {
            return null;
        }

        return ['deletePost' => [
            'label' => $label,
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
            'prompt' => html_entity_decode($prompt, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'url' => $url,
        ]];
    }

    private function isAllowedAction(string $url, string $method): bool
    {
        $resource = $this->actions->getResource($url, $method);
        return $resource !== null && $this->authorization->isAllowed($resource);
    }
}
