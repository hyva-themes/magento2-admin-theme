<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\CheckedImport;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\ImportExport\Controller\Adminhtml\Import\Start;

class StartCheckedImport
{
    private const HEADER = 'X-Hyva-Admin-Import';

    public function __construct(
        private readonly CheckedImport $checked,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly LockManagerInterface $locks,
        private readonly JsonFactory $results
    ) {
    }

    public function aroundExecute(Start $action, callable $proceed): ResultInterface
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || ($request->getHeader(self::HEADER) !== 'result'
            && $request->getPostValue(CheckedImport::PROOF) === null)
        ) {
            return $proceed();
        }
        if (!$request->isPost() || !$request->isXmlHttpRequest() || !$this->authorization->isAllowed(Start::ADMIN_RESOURCE)
            || !$this->formKey->validate($request) || $request->getPostValue('form_key') !== $request->getParam('form_key')
        ) {
            return $this->reject('unconfirmed', 403);
        }

        $fields = $request->getPostValue();
        $key = $this->checked->key($fields);
        if ($key === null || !$this->checked->matches($key, $fields) || !$this->locks->lock($key, 0)) {
            return $this->reject('unconfirmed');
        }
        try {
            $status = $this->checked->status($fields);
            $this->checked->remove($key);
            if ($status !== 'ready') {
                return $this->reject($status);
            }
            $stockFields = $fields;
            unset($stockFields[CheckedImport::PROOF]);
            $request->setPostValue($stockFields);
            try {
                return $proceed();
            } finally {
                $request->setPostValue($fields);
            }
        } finally {
            $this->locks->unlock($key);
        }
    }

    private function reject(string $status, int $code = 409): ResultInterface
    {
        return $this->results->create()->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader(self::HEADER, $status, true)->setHttpResponseCode($code)->setData([]);
    }
}
