<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Bulk;

use Magento\AsynchronousOperations\Model\AccessValidator;
use Magento\AsynchronousOperations\Model\ResourceModel\Operation\CollectionFactory;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Bulk\OperationInterface;

class OperationAccess
{
    public const RESOURCE = 'Magento_Logging::system_magento_logging_bulk_operations';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly AccessValidator $access,
        private readonly CollectionFactory $operations
    ) {
    }

    public function allows(mixed $uuid): bool
    {
        return is_string($uuid) && $uuid !== '' && strlen($uuid) <= 39
            && $this->authorization->isAllowed(self::RESOURCE) && $this->access->isAllowed($uuid);
    }

    public function retryableCodes(string $uuid, array $codes): array
    {
        if (!$codes) {
            return [];
        }

        $rows = $this->operations->create()
            ->addFieldToSelect([OperationInterface::ERROR_CODE, OperationInterface::STATUS])
            ->addFieldToFilter(OperationInterface::BULK_ID, $uuid)
            ->addFieldToFilter(OperationInterface::ERROR_CODE, ['in' => $codes]);
        $available = [];
        foreach ($rows->getConnection()->fetchAll($rows->getSelect()->distinct()) as $row) {
            $code = (int) $row[OperationInterface::ERROR_CODE];
            $available[$code] = ($available[$code] ?? true)
                && (int) $row[OperationInterface::STATUS] === OperationInterface::STATUS_TYPE_RETRIABLY_FAILED;
        }

        return array_keys(array_filter($available));
    }
}
