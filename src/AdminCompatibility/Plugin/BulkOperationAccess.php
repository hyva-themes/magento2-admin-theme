<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Bulk\OperationAccess;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\AsynchronousOperations\Controller\Adminhtml\Bulk\Retry;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Ui\Controller\Adminhtml\Export\GridToCsv;
use Magento\Ui\Controller\Adminhtml\Export\GridToXml;
use Magento\Ui\Controller\Adminhtml\Index\Render;

class BulkOperationAccess
{
    public const NATIVE_RETRY = 'hyva_admin_bulk_retry';

    private const SCOPED_COMPONENTS = [
        'bulk_details_form', 'bulk_details_form_modal', 'failed_operation_listing',
        'failed_operation_modal_listing', 'retriable_operation_listing', 'retriable_operation_modal_listing',
    ];

    public function __construct(
        private readonly OperationAccess $access,
        private readonly JsonFactory $json,
        private readonly RedirectFactory $redirects,
        private readonly ManagerInterface $messages,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function aroundExecute(Render|GridToCsv|GridToXml|Retry $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        $uuid = $request->getParam('uuid');
        if (!$action instanceof Retry) {
            if ($this->currentTheme->isSwitchedOn() && in_array($request->getParam('namespace'), self::SCOPED_COMPONENTS, true) && !$this->access->allows($uuid)) {
                return $this->json->create()->setHttpResponseCode(403)->setData(['error' => (string) __('Access denied.')]);
            }

            return $proceed();
        }

        if (!$request instanceof Http || $request->getQueryValue(self::NATIVE_RETRY) !== '1') {
            return $proceed();
        }
        if (!$request->isPost() || !$this->access->allows($uuid) || $request->getPostValue('uuid') !== $uuid) {
            return $this->json->create()->setHttpResponseCode(403)->setData(['error' => (string) __('Access denied.')]);
        }
        $operations = $request->getPostValue('operations_to_retry');
        $codes = $request->getParam('operations_to_retry') === $operations ? $this->codes($operations) : [];
        if ($codes && !array_diff($codes, $this->access->retryableCodes($uuid, $codes))) {
            return $proceed();
        }

        $this->messages->addErrorMessage(__('Select items that are still available to retry.'));

        return $this->redirects->create()->setPath('bulk/bulk/details', ['uuid' => $uuid, 'section' => 'retry']);
    }

    private function codes(mixed $operations): array
    {
        if (!is_array($operations) || count($operations) > 999) {
            return [];
        }
        $codes = [];
        foreach ($operations as $operation) {
            $code = is_array($operation) ? ($operation['error_code'] ?? null) : null;
            if (!is_string($code) || !preg_match('/\A-?\d{1,5}\z/', $code)) {
                return [];
            }
            $codes[] = (int) $code;
        }

        return array_unique($codes);
    }
}
