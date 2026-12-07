<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Grid;

use Hyva\AdminCompatibility\Model\Grid\View\GridViews;
use Hyva\AdminCompatibility\Model\Grid\View\ViewEditor;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;

/**
 * Changes a grid's views (hyva_admin_config/grid/views): personal views, the default and hidden views of the
 * signed-in administrator, and, with GridViews::SHARE_RESOURCE, the views shared with the team.
 *
 * POST, form encoded: form_key, namespace (the listing), action (ViewEditor::ACTIONS), ref (the view), label,
 * snapshot (JSON), share (1 to save a new view for the team) and refs[] (reorder). Answers {ok, ref, message} or
 * {ok: false, message} with 400 or 403.
 */
class Views extends Action implements HttpPostActionInterface
{
    /** Actions that only ever change what the team sees. */
    private const TEAM_ACTIONS = ['reset', 'reorder'];

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Validator $formKeyValidator,
        private readonly ViewEditor $editor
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
        $action = (string) $request->getParam('action');
        $share = $request->getParam('share') === '1';
        // Checked here as well as in the editor, so a team change never starts without the permission.
        if ((in_array($action, self::TEAM_ACTIONS, true) || ($action === 'create' && $share))
            && !$this->_authorization->isAllowed(GridViews::SHARE_RESOURCE)
        ) {
            return $this->fail($result, 403, (string) __('You don’t have permission to change the team’s views.'));
        }

        $snapshot = null;
        $raw = $request->getParam('snapshot');
        if (is_string($raw) && $raw !== '') {
            if (strlen($raw) > 32768) {
                return $this->fail($result, 400, (string) __('This view is too large to save.'));
            }
            try {
                $snapshot = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return $this->fail($result, 400, (string) __('The view’s filters and columns couldn’t be read. Reload the page and try again.'));
            }
        }
        $refs = $request->getParam('refs');

        try {
            $changed = $this->editor->run((string) $request->getParam('namespace'), $action, [
                'ref' => (string) $request->getParam('ref'),
                'label' => (string) $request->getParam('label'),
                'snapshot' => $snapshot,
                'share' => $share,
                'refs' => is_array($refs) ? array_values(array_filter($refs, 'is_string')) : [],
            ]);
        } catch (AuthorizationException $exception) {
            return $this->fail($result, 403, $exception->getMessage());
        } catch (LocalizedException $exception) {
            return $this->fail($result, 400, $exception->getMessage());
        }

        return $result->setData(['ok' => true] + $changed);
    }

    private function fail(Json $result, int $status, string $message): Json
    {
        return $result->setHttpResponseCode($status)->setData(['ok' => false, 'message' => $message]);
    }
}
