<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Controller\Adminhtml\User;

use Hyva\AdminShell\Api\UserSettingsInterface;
use Hyva\AdminShell\Model\UserSettings;
use Hyva\AdminShell\Model\UserSettings\CodeRegistry;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;

/**
 * Reads or writes one of the signed-in admin's settings documents (hyva_admin_settings/user/settings).
 *
 * POST, form encoded: form_key, code (a registered code open to the browser), action (get, set, merge or delete;
 * get by default) and, for set and merge, value (the document or merge patch as JSON). Answers with JSON:
 * {ok, code, value, version, updatedAt}, or {ok: false, message} with a 4xx status.
 */
class Settings extends Action implements HttpPostActionInterface
{
    private const ACTIONS = ['get', 'set', 'merge', 'delete'];

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Validator $formKeyValidator,
        private readonly CodeRegistry $registry,
        private readonly UserSettingsInterface $settings
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return $this->_auth->isLoggedIn();
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        if (!$this->formKeyValidator->validate($request)) {
            return $this->fail($result, 403, (string) __('Your session has expired. Reload the page and try again.'));
        }

        $code = (string) $request->getParam('code');
        $definition = $this->registry->get($code);
        if ($definition === null || !$definition->client) {
            return $this->fail($result, 404, (string) __('This setting isn’t available.'));
        }
        if ($definition->aclResource !== null && !$this->_authorization->isAllowed($definition->aclResource)) {
            return $this->fail($result, 403, (string) __('You don’t have permission to change this setting.'));
        }

        $action = (string) ($request->getParam('action') ?: 'get');
        if (!in_array($action, self::ACTIONS, true)) {
            return $this->fail($result, 400, (string) __('Unknown action.'));
        }

        try {
            if ($action === 'set' || $action === 'merge') {
                $raw = (string) $request->getParam('value');
                // Checked before decoding; the stored document is measured again once encoded.
                if (strlen($raw) > $definition->maxSize) {
                    return $this->fail($result, 413, (string) __('These settings are too large to save.'));
                }
                try {
                    $value = json_decode($raw, true, UserSettings::MAX_DEPTH + 1, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    $value = null;
                }
                if (!is_array($value)) {
                    return $this->fail($result, 400, (string) __('The settings couldn’t be read.'));
                }
                $action === 'set' ? $this->settings->set($code, $value) : $this->settings->merge($code, $value);
            } elseif ($action === 'delete') {
                $this->settings->delete($code);
            }
            $entry = $this->settings->getEntry($code);
        } catch (LocalizedException $exception) {
            return $this->fail($result, 400, $exception->getMessage());
        }

        return $result->setData([
            'ok' => true,
            'code' => $code,
            'value' => $entry['value'] ?? null,
            'version' => $entry['version'] ?? null,
            'updatedAt' => $entry['updatedAt'] ?? null,
        ]);
    }

    private function fail(Json $result, int $status, string $message): Json
    {
        return $result->setHttpResponseCode($status)->setData(['ok' => false, 'message' => $message]);
    }
}
