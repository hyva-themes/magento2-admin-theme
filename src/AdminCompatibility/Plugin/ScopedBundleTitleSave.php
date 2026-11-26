<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\ScopedBundleTitles;
use Magento\Bundle\Model\Product\SaveHandler;

class ScopedBundleTitleSave
{
    public function __construct(private readonly ScopedBundleTitles $titles)
    {
    }

    public function beforeExecute(SaveHandler $subject, mixed $entity): void
    {
        $this->titles->save($entity);
    }
}
