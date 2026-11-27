<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Magento\Framework\Model\AbstractModel;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Model\Integration;
use Magento\Integration\Model\ResourceModel\Integration as IntegrationResource;
use Magento\Integration\Model\ResourceModel\Integration\CollectionFactory;

class IntegrationCreation
{
    private bool $tracking = false;
    private int $createDepth = 0;
    private ?Integration $created = null;
    private int $createdId = 0;
    private bool $ambiguous = false;

    public function __construct(private readonly CollectionFactory $integrations)
    {
    }

    public function track(callable $save): array
    {
        $this->tracking = true;
        try {
            $result = $save();
            $created = $this->created;
            $identity = !$this->ambiguous && $created && (int) $created->getId() === $this->createdId
                && $created->getConsumerId() ? [
                'id' => $this->createdId,
                'consumer' => (int) $created->getConsumerId(),
            ] : null;

            return [$result, $identity];
        } finally {
            $this->tracking = false;
            $this->created = null;
            $this->createdId = 0;
            $this->ambiguous = false;
        }
    }

    public function aroundCreate(IntegrationServiceInterface $service, callable $proceed, array $data): mixed
    {
        if (!$this->tracking) {
            return $proceed($data);
        }

        ++$this->createDepth;
        try {
            return $proceed($data);
        } finally {
            --$this->createDepth;
        }
    }

    public function aroundSave(IntegrationResource $resource, callable $proceed, AbstractModel $model): mixed
    {
        if ($this->createDepth !== 1 || !$model instanceof Integration || $model->getId() !== null) {
            return $proceed($model);
        }

        $result = $proceed($model);
        if ((int) $model->getId() > 0) {
            $this->ambiguous = $this->ambiguous || $this->created !== null;
            $this->created = $model;
            $this->createdId = (int) $model->getId();
        }

        return $result;
    }

    public function exists(array $identity, bool $requireInactive = false): bool
    {
        $row = $this->integrations->create()->addFieldToFilter(Integration::ID, $identity['id'])->getFirstItem();

        return (int) $row->getId() === $identity['id']
            && (int) $row->getConsumerId() === $identity['consumer']
            && (int) $row->getSetupType() === Integration::TYPE_MANUAL
            && (!$requireInactive || $row->getStatus() === Integration::STATUS_INACTIVE);
    }
}
