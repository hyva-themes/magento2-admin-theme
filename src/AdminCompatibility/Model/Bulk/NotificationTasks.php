<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Bulk;

use Magento\AdminNotification\Model\ResourceModel\System\Message\Collection\Synchronized;
use Magento\AsynchronousOperations\Model\ResourceModel\Bulk\CollectionFactory;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Bulk\BulkSummaryInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class NotificationTasks implements ArgumentInterface
{
    public const DISMISS = 'hyva_admin_bulk_dismiss';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UserContextInterface $user,
        private readonly ObjectManagerInterface $objects,
        private readonly CollectionFactory $bulks,
        private readonly UrlInterface $urls
    ) {
    }

    public function rows(): array
    {
        $userId = (int) $this->user->getUserId();
        if (!$userId || $this->user->getUserType() !== UserContextInterface::USER_TYPE_ADMIN
            || !$this->authorization->isAllowed(OperationAccess::RESOURCE)
            || !$this->authorization->isAllowed('Magento_AdminNotification::show_list')
            || !class_exists(Synchronized::class)
        ) {
            return [];
        }

        $messages = $this->objects->create(Synchronized::class)->toArray()['items'] ?? [];
        $uuids = array_column($messages, 'uuid');
        if (!$uuids) {
            return [];
        }
        $owned = $this->bulks->create()
            ->addFieldToFilter('uuid', ['in' => $uuids])
            ->addFieldToFilter('user_id', $userId)
            ->addFieldToFilter('user_type', UserContextInterface::USER_TYPE_ADMIN)
            ->getColumnValues('uuid');

        $rows = [];
        foreach ($messages as $message) {
            $uuid = $message['uuid'] ?? null;
            if (!is_string($uuid) || !in_array($uuid, $owned, true)) {
                continue;
            }
            $rows[$uuid] = [
                'uuid' => $uuid,
                'text' => strip_tags(str_replace('<strong>', ' <strong>', (string) $message['text'])),
                'dismissible' => in_array($message['status'] ?? null, [
                    BulkSummaryInterface::FINISHED_SUCCESSFULLY,
                    BulkSummaryInterface::FINISHED_WITH_FAILURE,
                ], true),
                'details' => $this->urls->getUrl('bulk/bulk/details', ['uuid' => $uuid]),
            ];
        }

        return array_values($rows);
    }

    public function dismissUrl(): string
    {
        return $this->urls->getUrl('bulk/notification/dismiss', ['_query' => [self::DISMISS => '1']]);
    }

    public function dismissibleIds(array $rows): array
    {
        return array_column(array_filter($rows, static fn (array $row): bool => $row['dismissible']), 'uuid');
    }
}
