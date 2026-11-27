<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Magento\Framework\Controller\Result\Json;
use Magento\MediaStorage\Controller\Adminhtml\System\Config\System\Storage\Status;
use Magento\MediaStorage\Model\File\Storage;
use Magento\MediaStorage\Model\File\Storage\Flag;

class MediaSynchronizationStatus
{
    public function __construct(private readonly Storage $storage)
    {
    }

    public function afterExecute(Status $subject, Json $result): Json
    {
        $request = $subject->getRequest();
        if ($request->getHeader('X-Hyva-Media-Storage') !== 'status') {
            return $result;
        }

        $target = $request->getParam('storage');
        $connection = $request->getParam('connection');
        $flag = $this->storage->getSyncFlag();
        $data = $flag->getFlagData();
        $finished = in_array((int) $flag->getState(), [Flag::STATE_FINISHED, Flag::STATE_NOTIFIED], true);
        if ($finished && is_array($data) && empty($data['has_errors']) && is_string($target)
            && isset($data['destination_storage_type'])
            && $target === (string) $data['destination_storage_type']
            && ($connection === (string) ($data['destination_connection_name'] ?? '')
                || $target === (string) Storage::STORAGE_MEDIA_FILE_SYSTEM)
        ) {
            $result->setHeader('X-Hyva-Media-Storage', 'synchronized', true);
        }

        return $result;
    }
}
