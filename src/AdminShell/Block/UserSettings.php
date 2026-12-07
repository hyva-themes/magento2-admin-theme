<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block;

use Hyva\AdminShell\Api\UserSettingsInterface;
use Hyva\AdminShell\Model\UserSettings\CodeRegistry;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Context;

/**
 * Prints the user settings client (user-settings.js) and its configuration in the head, before appearance.js:
 * the endpoint, the codes open to the browser and the signed-in admin's documents for the inline codes, so they
 * are reconciled with the browser's copy before the first paint. Prints nothing without a signed-in admin.
 */
class UserSettings extends AbstractBlock
{
    public const ELEMENT_ID = 'hyva-admin-user-settings';

    public function __construct(
        Context $context,
        private readonly UserSettingsInterface $settings,
        private readonly CodeRegistry $registry,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly FormKey $formKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getConfig(): ?array
    {
        $userId = (int) $this->session->getUser()?->getId();
        if ($userId <= 0) {
            return null;
        }

        $codes = [];
        $entries = [];
        foreach ($this->registry->getAll() as $code => $definition) {
            if (!$definition->client
                || ($definition->aclResource !== null && !$this->authorization->isAllowed($definition->aclResource))) {
                continue;
            }
            $codes[$code] = ['inline' => $definition->inline, 'maxSize' => $definition->maxSize];
            if (!$definition->inline) {
                continue;
            }
            try {
                $entry = $this->settings->getEntry($code, $userId);
            } catch (\Throwable $exception) {
                // The page still renders from the browser's copy, for instance before setup:upgrade adds the table.
                $this->_logger->warning('Hyvä Admin user settings could not be read.', ['exception' => $exception]);
                $codes[$code]['inline'] = false;
                continue;
            }
            $entries[$code] = $entry === null ? null : [
                'value' => $entry['value'] === [] ? new \stdClass() : $entry['value'],
                'version' => $entry['version'],
                'updatedAt' => $entry['updatedAt'],
            ];
        }

        return [
            'url' => $this->getUrl('hyva_admin_settings/user/settings'),
            'formKey' => $this->formKey->getFormKey(),
            'now' => time(),
            'codes' => $codes === [] ? new \stdClass() : $codes,
            'entries' => $entries === [] ? new \stdClass() : $entries,
        ];
    }

    protected function _toHtml(): string
    {
        $config = $this->getConfig();
        if ($config === null) {
            return '';
        }

        return '<script type="application/json" id="' . self::ELEMENT_ID . '">'
            . json_encode($config, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)
            . '</script>' . "\n"
            . '<script src="' . $this->_escaper->escapeUrl($this->getViewFileUrl('Hyva_AdminShell::js/user-settings.js'))
            . '"></script>';
    }
}
